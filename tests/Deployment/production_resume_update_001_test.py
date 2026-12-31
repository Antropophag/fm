#!/usr/bin/env python3
"""Resume only the failed immutable candidate; reject before touching writers."""
import hashlib
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]

class ResumeUpdate(unittest.TestCase):
    def run_case(self, mode):
        with tempfile.TemporaryDirectory(prefix='fm-resume-') as tmp:
            root = Path(tmp)
            env_file = root / 'config.env'
            env_file.write_text('fixture=true\n')
            digest = hashlib.sha256(env_file.read_bytes()).hexdigest()
            state = 'installed' if mode in ['installed','integration'] else 'initializing' if mode == 'initializing' else 'failed'
            receipt = root / 'installed'
            receipt.write_text(f'state={state}\nconfig_hash={"0"*64 if mode=="config" else digest}\nsource={"b"*40 if mode=="source" else "a"*40}\nimage=fixture\n')
            if mode == 'history':
                (root/'installed.env').write_bytes(env_file.read_bytes())
                receipt.write_text(receipt.read_text().replace('state=failed','state=installed')+'image_id=next-image\n')
                env_file.write_text('fixture=true\nFMONITOR_INSPECTION_WRITE_MODE=atomic\n')
            script = r'''
source "$REPO/deploy/production/recovery.sh"
fail(){ printf 'reject:%s\n' "$1" >>"$TRACE"; exit 64; }
note(){ :; }
lock(){ :; }; prereq(){ :; }
ensure_unowned_or_owned(){ echo ownership >>"$TRACE"; [[ $MODE != ownership ]]; }
installed(){ echo installed-check >>"$TRACE"; }
image(){ echo image-check >>"$TRACE"; IMAGE_ID=next-image; [[ $MODE != image ]]; }
installed_image(){ echo receipt-image-check >>"$TRACE"; [[ $MODE != receipt_image ]]; }
stop_all_writers(){ echo stop >>"$TRACE"; }
provision(){ echo provision >>"$TRACE"; [[ $MODE != provision ]]; }
start_services(){ echo start >>"$TRACE"; [[ $MODE != start ]]; }
receipt(){ echo "receipt:$1" >>"$TRACE"; }
qualify_integrations(){ echo integration-failed >>"$TRACE"; return 1; }
installed_database_image(){ :; }
COMPOSE_PROJECT_NAME=fixture
backup_core(){ echo backup >>"$TRACE"; }
recovery_verify_bundle(){ echo verified >>"$TRACE"; }
rotate_after_success(){ :; }
docker(){ printf aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; }
if [[ $MODE == history ]]; then
  source "$REPO/deploy/production/hybrid.sh"
  HD=$FMONITOR_DEPLOY_STATE_DIR; HYBRID=true
  regular_private(){ test -f "$1"; }
  hybrid_history_stopped(){ echo stopped >>"$TRACE"; }
  hybrid_preflight(){ echo "probe:$1" >>"$TRACE"; }
  hybrid_choose(){ MODE=maintenance; }
  hybrid_maintenance(){ echo slots >>"$TRACE"; }
  provision(){ echo interrupted >>"$TRACE"; exit 93; }
  update_cmd
elif [[ $MODE == integration ]]; then update_cmd; else resume_update_cmd; fi
'''
            env = dict(os.environ, REPO=str(ROOT), MODE=mode, TRACE=str(root/'trace'),
                       ENV_FILE=str(env_file), FMONITOR_DEPLOY_STATE_DIR=str(root), FMONITOR_BACKUP_ROOT=str(root/'backups'),
                       FMONITOR_SOURCE_REVISION=('b' if mode=='integration' else 'a')*40, FMONITOR_RUNTIME_IMAGE='fixture')
            result = subprocess.run(['bash','-euo','pipefail','-c',script], env=env, capture_output=True, text=True)
            events = (root/'trace').read_text().splitlines() if (root/'trace').exists() else []
            return result.returncode, events

    def test_history_switch_is_resumable_before_provision(self):
        code, events = self.run_case('history')
        self.assertEqual(93,code)
        self.assertIn('probe:router',events)
        self.assertEqual(['verified','slots','receipt:failed','interrupted'],events[-4:])

    def test_installed_is_read_only(self):
        code, events = self.run_case('installed')
        self.assertEqual((0, ['installed-check','receipt-image-check']), (code,events))

    def test_failed_candidate_resumes_after_all_identity_checks(self):
        code, events = self.run_case('success')
        self.assertEqual(0,code)
        self.assertEqual(['ownership','image-check','receipt-image-check','stop','provision','start','receipt:installed'],events)

    def test_mismatch_and_unowned_receipts_do_not_touch_writers(self):
        for mode in ['initializing','ownership','config','source','image','receipt_image']:
            with self.subTest(mode=mode):
                code, events = self.run_case(mode)
                self.assertNotEqual(0,code)
                self.assertNotIn('stop',events)
                self.assertNotIn('receipt:installed',events)

    def test_external_integration_failure_keeps_healthy_updated_app_running(self):
        code, events = self.run_case('integration')
        self.assertEqual(0,code)
        self.assertLess(events.index('backup'),events.index('verified'))
        self.assertLess(events.index('verified'),events.index('provision'))
        self.assertLess(events.index('start'),events.index('integration-failed'))
        self.assertLess(events.index('receipt:installed'),events.index('integration-failed'))
        self.assertNotIn('stop',events)
        self.assertNotIn('receipt:failed',events)

    def test_provision_or_health_failure_never_marks_installed(self):
        for mode in ['provision','start']:
            with self.subTest(mode=mode):
                code, events = self.run_case(mode)
                self.assertNotEqual(0,code)
                self.assertNotIn('receipt:installed',events)
                self.assertEqual('stop',events[-1])
                self.assertNotIn('integration-failed',events)

if __name__ == '__main__':
    unittest.main()
