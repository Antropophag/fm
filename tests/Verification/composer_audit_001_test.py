import sys
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'tools/verification'))
import composer_audit as audit


class ComposerAuditTest(unittest.TestCase):
    def test_composer_json_shapes(self):
        item = {'advisoryId': 'one'}
        self.assertEqual(set(), audit.findings({'advisories': []}))
        self.assertEqual({('a', 'one'), ('b', 'one')}, audit.findings({
            'advisories': {'a': [item], 'b': {'2': item}},
        }))

    @patch.object(audit.subprocess, 'check_output', return_value=b'base')
    @patch.object(audit, 'audit')
    def test_new_advisory_fails_even_when_total_does_not_change(self, scan, git):
        scan.side_effect = [{('a', 'new')}, {('a', 'old')}]
        self.assertEqual(1, audit.main('base'))
        git.assert_called_once_with(['git', 'show', 'base:composer.lock'])

    @patch.object(audit, 'audit', return_value={('a', 'known')})
    def test_unchanged_lock_and_nightly_are_inventory_only(self, scan):
        with patch.object(audit.subprocess, 'check_output', return_value=Path('composer.lock').read_bytes()):
            self.assertEqual(0, audit.main('base'))
        scan.assert_called_once()
        with patch('builtins.print') as output:
            self.assertEqual(0, audit.main(''))
            self.assertIn('::warning::', output.call_args.args[0])


if __name__ == '__main__':
    unittest.main()
