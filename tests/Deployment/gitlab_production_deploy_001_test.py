#!/usr/bin/env python3
"""PRODUCTION-HANDOFF-001 H08: execute the GitLab job with isolated adapters."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

import yaml

ROOT = Path(__file__).resolve().parents[2]
STALE_MESSAGE = 'Pipeline source is no longer the current corporate main; update stopped.'
SOURCE_CHECK = [
    ['git', 'branch', '--show-current'], ['git', 'config', 'branch.main.remote'],
    ['git', 'pull', '--ff-only', 'upstream', 'refs/heads/main'],
    ['git', 'rev-parse', '--verify', 'HEAD'], ['git', 'rev-parse', '--verify', 'FETCH_HEAD'],
]
UPDATE = [['make', 'resume-update'], ['make', 'status'], ['make', 'update'],
          ['make', 'public-check'], ['make', 'status']]


class ProductionRunner(unittest.TestCase):
    def config(self):
        path = ROOT / '.gitlab-ci.yml'
        self.assertTrue(path.is_file(), 'INTENDED_RED: corporate GitLab deployment job is missing')
        value = yaml.safe_load(path.read_text())
        self.assertEqual({'stages', 'reconcile_fm2_updates', 'deploy_fm2_production', 'rollback_fm2_production', 'nightly_fm2_backup', 'enable_fm2_hybrid', 'enable_fm2_otiz_display', 'enable_fm2_osticket', 'enable_fm2_mail_worker', 'disable_fm2_mail_worker', 'enable_fm2_inspection_history', 'monitor_fm2_public', 'monitor_fm2_midpoint'}, set(value))
        self.assertEqual(['deploy'], value['stages'])
        recovery = value['reconcile_fm2_updates']
        activation = value['enable_fm2_otiz_display']
        for key in ('rules', 'environment', 'resource_group', 'tags', 'interruptible'):
            self.assertEqual(activation[key], recovery[key])
        self.assertEqual([], recovery['needs'])  # Available after failed rotation.
        self.assertEqual(activation['script'][:7], recovery['script'][:7])
        self.assertEqual(['EXPECTED_SOURCE="$CI_COMMIT_SHA" bash deploy/production/manage reconcile-updates --env-file .env',
                          'make status'], recovery['script'][7:])
        job = value['deploy_fm2_production']
        self.assertEqual('deploy', job['stage'])
        self.assertEqual(['web-03'], job['tags'])
        self.assertEqual([{'if': '$CI_COMMIT_BRANCH == "main" && $CI_PIPELINE_SOURCE != "schedule"'}], job['rules'])
        self.assertEqual('web-03-fm2', job['resource_group'])
        self.assertIs(False, job['interruptible'])
        self.assertEqual({'exit_codes': 42}, job['allow_failure'])
        self.assertNotIn('after_script', job, 'deployment steps must preserve failure status')
        self.assertNotIn('before_script', job, 'preflight and deployment share one checked script')
        self.assertEqual('cd /opt/fm2', job['script'][0])
        policy = json.loads((ROOT / '.quality-graph/verification-policy.json').read_text())
        self.assertIn('.gitlab-ci.yml', next(b for b in policy['boundaries'] if b['name'] == 'delivery-policy')['patterns'])
        return job

    def test_activation_requires_a_successful_deploy_and_matching_live_revision(self):
        deployment = self.config()
        job = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())['enable_fm2_hybrid']
        for key in ('stage', 'resource_group', 'tags', 'interruptible'):
            self.assertEqual(deployment[key], job[key])
        self.assertEqual(['deploy_fm2_production'], job['needs'])
        self.assertEqual({'name': 'production'}, job['environment'])
        self.assertEqual([{'if': '$CI_PIPELINE_SOURCE == "push" && $CI_COMMIT_BRANCH == "main" && '
                                '$CI_COMMIT_REF_PROTECTED == "true"',
                           'when': 'manual', 'allow_failure': True}], job['rules'])
        self.assertEqual('cd /opt/fm2', job['script'][0])
        script = '''
        git(){
          case $1 in
            branch) echo main;; config) echo upstream;;
            rev-parse) echo "$CI_COMMIT_SHA";;
            ls-remote) test "$2" = upstream && echo "$REMOTE";;
            status) echo "$DIRTY";; *) exit 99;;
          esac
        }
        docker(){ test "$1" = inspect && echo "$LIVE"; }
        make(){ echo "$1"; }
        ''' + '\n'.join(job['script'][1:])
        for remote, live, dirty, calls in [('new','new','',['status','hybrid-enable','public-check','status']),
                                            ('old','new','',[]), ('new','new','changed',[]),
                                            ('new','old','',['status'])]:
            result = subprocess.run(['bash','-eu','-c',script], capture_output=True, text=True,
                                    env=dict(os.environ, CI_COMMIT_SHA='new', REMOTE=remote, LIVE=live, DIRTY=dirty))
            self.assertEqual('hybrid-enable' in calls, result.returncode == 0, result.stderr)
            self.assertEqual(calls, result.stdout.splitlines())

    def test_manual_activations_stop_on_stale_checkout_or_remote(self):
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        adapters = """
        git(){
          case $1 in
            branch) echo main;; config) echo upstream;;
            rev-parse) echo "$CHECKOUT";; ls-remote) echo "$REMOTE";;
            status) :;; *) exit 99;;
          esac
        }
        make(){ echo "$1"; }
        docker(){ echo "$CI_COMMIT_SHA"; }
        bash(){ echo "$1"; }
        """
        for name in ('enable_fm2_hybrid', 'enable_fm2_otiz_display', 'enable_fm2_osticket',
                     'enable_fm2_mail_worker', 'disable_fm2_mail_worker'):
            script = adapters + '\n'.join(config[name]['script'][1:])
            current, stale = 'a' * 40, 'b' * 40
            for checkout, remote in [(current, current), (stale, current), (current, stale)]:
                with self.subTest(job=name, checkout=checkout, remote=remote):
                    result = subprocess.run(['bash', '-eo', 'pipefail', '-c', script],
                                            capture_output=True, text=True,
                                            env=dict(os.environ, CI_COMMIT_SHA=stale, CI_DEBUG_TRACE='false',
                                                     CHECKOUT=checkout, REMOTE=remote))
                    self.assertNotEqual(0, result.returncode)
                    self.assertEqual('', result.stdout)

    def test_inspection_history_requires_protected_manual_activation_and_exact_source(self):
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        job = config['enable_fm2_inspection_history']
        self.assertEqual(dict(config['enable_fm2_otiz_display'], script=job['script']), job)
        self.assertEqual('cd /opt/fm2', job['script'][0])
        self.assertEqual(['make status',
                          'EXPECTED_SOURCE="$CI_COMMIT_SHA" bash deploy/production/manage enable-inspection-history --env-file .env',
                          'make public-check', 'make status'], job['script'][-4:])
        script = r'''
        git(){
          case "$*" in
            'branch --show-current') echo "$BRANCH";;
            'rev-parse --verify HEAD') echo "$CHECKOUT";;
            'config branch.main.remote') echo "$UPSTREAM";;
            'ls-remote --exit-code upstream refs/heads/main') printf '%s\trefs/heads/main\n' "$REMOTE";;
            'status --porcelain --untracked-files=all') echo "$DIRTY";;
            *) return 99;;
          esac
          test "$1" != "$FAIL"
        }
        make(){ echo "$*"; test "make-$1" != "$FAIL"; }
        bash(){ echo "$EXPECTED_SOURCE $*"; test manage != "$FAIL"; }
        ''' + '\n'.join(job['script'][1:])
        current, stale = 'a' * 40, 'b' * 40
        approved = dict(CI_PROJECT_ID='26', GITLAB_USER_ID='35', GITLAB_USER_LOGIN='ts.grishin',
                        CI_COMMIT_SHA=current, BRANCH='main', CHECKOUT=current, UPSTREAM='upstream',
                        REMOTE=current, DIRTY='', FAIL='')
        calls = ['status', current + ' deploy/production/manage enable-inspection-history --env-file .env',
                 'public-check', 'status']
        rejected = [dict(CI_PROJECT_ID='27'), dict(GITLAB_USER_ID='36'), dict(GITLAB_USER_LOGIN='other'),
                    dict(GITLAB_USER_ID=''), dict(CI_DEBUG_TRACE='true'), dict(BRANCH='feature'),
                    dict(CHECKOUT=stale), dict(UPSTREAM='.'), dict(REMOTE=stale), dict(DIRTY='?? local'),
                    dict(CI_COMMIT_SHA='0' * 40, CHECKOUT='0' * 40, REMOTE='0' * 40),
                    dict(FAIL='ls-remote'), dict(FAIL='status')]
        cases = [({}, calls), ({'FAIL': 'make-status'}, calls[:1]),
                 ({'FAIL': 'manage'}, calls[:2]), ({'FAIL': 'make-public-check'}, calls[:3])]
        for changes, expected in cases + [(case, []) for case in rejected]:
            with self.subTest(changes=changes):
                result = subprocess.run(['bash', '-eu', '-c', script], capture_output=True, text=True,
                                        env=dict(approved, **changes))
                self.assertEqual(not changes, result.returncode == 0, result.stderr)
                self.assertEqual(expected, result.stdout.splitlines())

    def test_mail_switch_uses_protected_deploy_and_can_stop_unhealthy_worker(self):
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        baseline = config['enable_fm2_otiz_display']
        for action in ('enable', 'disable'):
            script = [line.replace('enable-otiz-display', action+'-mail-worker') for line in baseline['script']]
            if action == 'disable':
                script.remove('make status')  # Rollback must not require the mail process to be healthy.
            self.assertEqual(dict(baseline, script=script), config[action+'_fm2_mail_worker'])

    def test_osticket_requires_manual_protected_deploy_without_inline_secrets(self):
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        job = config['enable_fm2_osticket']
        baseline = config['enable_fm2_otiz_display']
        for field in ('stage','tags','needs','resource_group','interruptible','environment','rules'):
            self.assertEqual(baseline[field], job[field])
        self.assertEqual([line.replace('enable-otiz-display','enable-osticket') for line in baseline['script']], job['script'])

    def test_otiz_activation_is_manual_and_uses_the_installed_revision(self):
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        job = config['enable_fm2_otiz_display']
        hybrid = config['enable_fm2_hybrid']
        for key in ('stage','tags','needs','resource_group','interruptible','environment','rules'):
            self.assertEqual(hybrid[key], job[key])
        self.assertEqual('cd /opt/fm2', job['script'][0])
        self.assertNotIn('DISPLAY_KEY', str(job))
        self.assertEqual(hybrid['script'][1:6], job['script'][2:7])
        self.assertEqual(['make status', 'EXPECTED_SOURCE="$CI_COMMIT_SHA" bash deploy/production/manage enable-otiz-display --env-file .env',
                          'make public-check', 'make status'], job['script'][-4:])
        self.assertIn('CI_DEBUG_TRACE', job['script'][1])

    def test_public_monitor_is_an_isolated_schedule(self):
        deployment = self.config()
        config = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())
        job = config['monitor_fm2_public']
        delayed = dict(job, rules=[dict(job['rules'][0], when='delayed', start_in='5 minutes')])
        self.assertEqual(delayed, config['monitor_fm2_midpoint'])
        for key in ('stage', 'resource_group', 'tags', 'interruptible'):
            self.assertEqual(deployment[key], job[key])
        self.assertEqual([{'if': '$CI_PIPELINE_SOURCE == "schedule" && $CI_COMMIT_BRANCH == "main" && '
                                '$CI_COMMIT_REF_PROTECTED == "true" && $FM2_PUBLIC_MONITOR == "1" && $FM2_NIGHTLY_BACKUP != "1"'}], job['rules'])
        self.assertEqual(['cd /opt/fm2', 'test "$(git branch --show-current)" = main', 'make public-check'], job['script'])
        self.assertFalse(job.get('allow_failure', False))

    def test_schedule_only_backs_up_the_installed_version(self):
        deployment = self.config()
        job = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())['nightly_fm2_backup']
        for key in ('stage', 'resource_group', 'tags', 'interruptible'):
            self.assertEqual(deployment[key], job[key])
        self.assertEqual([{'if': '$CI_PIPELINE_SOURCE == "schedule" && $CI_COMMIT_BRANCH == "main" && '
                                '$CI_COMMIT_REF_PROTECTED == "true" && $FM2_NIGHTLY_BACKUP == "1" && $FM2_PUBLIC_MONITOR != "1"'}], job['rules'])
        self.assertEqual(['cd /opt/fm2', 'test "$(git branch --show-current)" = main',
                          'make nightly-backup', 'make public-check', 'make status'], job['script'])
        self.assertFalse(job.get('allow_failure', False))

    def test_rollback_is_manual_serialized_and_pinned(self):
        deployment = self.config()
        job = yaml.safe_load((ROOT / '.gitlab-ci.yml').read_text())['rollback_fm2_production']
        for key in ('stage', 'resource_group', 'tags', 'interruptible'):
            self.assertEqual(deployment[key], job[key])
        self.assertEqual({'name': 'production'}, job['environment'])
        self.assertEqual([{'if': '$CI_PIPELINE_SOURCE != "schedule" && $CI_COMMIT_BRANCH == "main" && $CI_COMMIT_REF_PROTECTED == "true"',
                           'when': 'manual', 'allow_failure': True}], job['rules'])
        self.assertEqual(['cd /opt/fm2', 'test "$(git branch --show-current)" = main',
                          'test "$(git rev-parse HEAD)" = "$CI_COMMIT_SHA"',
                          'test -n "${EXPECTED_GENERATION:-}"',
                          'EXPECTED_SOURCE="$CI_COMMIT_SHA" make rollback', 'make public-check', 'make status'], job['script'])

    def run_job(self, mode='success', exit_42_at=-1):
        job = self.config()
        with tempfile.TemporaryDirectory(prefix='fm-runner-') as temp:
            root = Path(temp)
            bin_dir = root / 'bin'
            bin_dir.mkdir()
            env_file = root / '.env'
            env_file.write_text('PRIVATE_SENTINEL=never-log-or-rewrite\n')
            before = env_file.read_bytes()
            adapter = '''#!/usr/bin/env python3
import json,os,pathlib,sys
name=pathlib.Path(sys.argv[0]).name;args=sys.argv[1:];root=pathlib.Path(os.environ['FM_RUNNER_FIXTURE']);trace=root/'trace'
prior=[json.loads(x) for x in trace.read_text().splitlines()] if trace.exists() else []
with trace.open('a') as out:out.write(json.dumps([name,*args])+'\\n')
mode=os.environ['FM_RUNNER_MODE']
if len(prior)==int(os.environ['FM_RUNNER_EXIT_42_AT']):sys.exit(42)
if name=='git':
 if args==['branch','--show-current']:print('feature' if mode=='branch' else 'main')
 elif args==['config','branch.main.remote']:print('upstream')
 elif args==['pull','--ff-only','upstream','refs/heads/main']:
  if mode=='pull':sys.exit(13)
 elif args==['rev-parse','--verify','HEAD']:print('a'*40 if mode in ('source','local_ahead') else 'b'*40)
 elif args==['rev-parse','--verify','FETCH_HEAD']:print('a'*40 if mode=='source' else 'b'*40)
 else:sys.exit(91)
elif args==['status']:
 count=sum(x==['make','status'] for x in prior)
 sys.exit(12 if (mode=='preflight' and count==0) or (mode=='postflight' and count==1) else 0)
elif args==['public-check']:sys.exit(16 if mode=='bad_gateway' else 0)
elif args==['resume-update']:sys.exit(15 if mode=='resume' else 0)
elif args==['update']:sys.exit(14 if mode=='update' else 0)
else:sys.exit(92)
'''
            for name in ['git', 'make']:
                p = bin_dir / name
                p.write_text(adapter)
                p.chmod(0o700)
            env = os.environ.copy()
            env.update(PATH=str(bin_dir) + os.pathsep + env['PATH'],
                       FM_RUNNER_FIXTURE=str(root), FM_RUNNER_MODE=mode,
                       FM_RUNNER_EXIT_42_AT=str(exit_42_at),
                       CI_COMMIT_SHA={'invalid_sha': 'invalid', 'zero_sha': '0' * 40}.get(mode, 'b' * 40))
            # The real job's fixed server cwd is mapped to an isolated temporary checkout.
            script = '\n'.join(['cd "$FM_RUNNER_FIXTURE"', *job['script'][1:]])
            result = subprocess.run(['bash', '-eo', 'pipefail', '-c', script], env=env,
                                    capture_output=True, text=True, timeout=10)
            calls = [json.loads(x) for x in (root / 'trace').read_text().splitlines()]
            self.assertEqual(before, env_file.read_bytes())
            self.assertNotIn('never-log-or-rewrite', result.stdout + result.stderr)
            output = result.stdout + result.stderr
            if mode == 'source':
                self.assertEqual([STALE_MESSAGE], output.splitlines())
            else:
                self.assertNotIn(STALE_MESSAGE, output)
                self.assertNotEqual(42, result.returncode)
            return result.returncode, calls

    def test_successful_update_uses_preflight_exact_source_and_postflight(self):
        code, calls = self.run_job()
        self.assertEqual(0, code)
        self.assertEqual(SOURCE_CHECK + UPDATE, calls)

    def test_real_exit_42_is_a_hard_failure_at_every_step(self):
        steps = SOURCE_CHECK + UPDATE
        for index, step in enumerate(steps):
            with self.subTest(index=index, step=step):
                code, calls = self.run_job(exit_42_at=index)
                self.assertNotEqual(0, code)
                self.assertEqual(steps[:index + 1], calls)

    def test_unconfirmed_mismatch_is_a_hard_failure(self):
        for mode in ('local_ahead', 'invalid_sha', 'zero_sha'):
            with self.subTest(mode=mode):
                code, calls = self.run_job(mode)
                self.assertNotEqual(0, code)
                self.assertFalse(any(call[0] == 'make' for call in calls))

    def test_bad_gateway_fails_an_internally_healthy_deploy(self):
        code, calls = self.run_job('bad_gateway')
        self.assertNotEqual(0, code)
        self.assertEqual(['make', 'public-check'], calls[-1])

    def test_wrong_branch_stops_before_preflight_and_pull(self):
        code, calls = self.run_job('branch')
        self.assertNotEqual(0, code)
        self.assertEqual([['git', 'branch', '--show-current']], calls)

    def test_preflight_failure_after_exact_source_does_not_update(self):
        code, calls = self.run_job('preflight')
        self.assertNotEqual(0, code)
        self.assertEqual(SOURCE_CHECK + UPDATE[:2], calls)

    def test_failed_resume_stops_before_status_or_new_update(self):
        code, calls = self.run_job('resume')
        self.assertNotEqual(0, code)
        self.assertEqual(['make', 'resume-update'], calls[-1])
        self.assertNotIn(['make', 'update'], calls)

    def test_pull_failure_does_not_update(self):
        code, calls = self.run_job('pull')
        self.assertNotEqual(0, code)
        self.assertEqual(SOURCE_CHECK[:3], calls)
        self.assertNotIn(['make', 'update'], calls)

    def test_superseded_source_does_not_update(self):
        code, calls = self.run_job('source')
        self.assertEqual(42, code)
        self.assertEqual(SOURCE_CHECK, calls)

    def test_update_failure_stays_failed_without_start_or_retry(self):
        code, calls = self.run_job('update')
        self.assertNotEqual(0, code)
        self.assertEqual(['make', 'update'], calls[-1])
        self.assertEqual(1, calls.count(['make', 'update']))

    def test_postflight_failure_is_not_reported_successful(self):
        code, calls = self.run_job('postflight')
        self.assertNotEqual(0, code)
        self.assertEqual(['make', 'status'], calls[-1])
        self.assertEqual(1, calls.count(['make', 'update']))


if __name__ == '__main__':
    unittest.main()
