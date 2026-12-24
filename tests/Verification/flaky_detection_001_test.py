import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'tools/verification'))
import flaky


class StabilityTest(unittest.TestCase):
    def test_added_and_modified_registered_files_since_branch_point(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            def git(*args):
                return subprocess.check_output(['git', *args], cwd=root).decode().strip()
            def commit():
                git('add', '.')
                git('-c', 'user.name=test', '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'fixture')
            git('init', '-q')
            for name in ['old', 'unchanged', 'deleted']:
                (root / name).write_text('before')
            commit()
            git('switch', '-qc', 'base')
            (root / 'unchanged').unlink()
            commit()
            git('switch', '-q', '--detach', 'HEAD~1')
            (root / 'deleted').unlink()
            for name in ['old', 'new', 'helper']:
                (root / name).write_text('after')
            commit()
            rows = [('unit', 'python3', name) for name in ['old', 'new', 'unchanged', 'deleted']]
            self.assertEqual(rows[:2], flaky.select('base', rows, root))

    def test_counts(self):
        for group, count in [('unit', 5), ('integration', 3), ('e2e', 3), ('governance', 3)]:
            self.assertEqual(count, flaky.attempts(group, 'tests/grace_test.php'))
        for marker in ('concurrency', 'parallel', 'race'):
            self.assertEqual(10, flaky.attempts('integration', f'tests/queue_{marker}_test.php'))

    @patch('builtins.print')
    def test_any_failure_stays_red_and_later_files_still_run(self, output):
        good = {'outcome': 'GREEN', 'exit_code': 0}
        bad = {'outcome': 'RED', 'exit_code': 1}
        rows = [('integration', 'php', name) for name in ['mixed', 'broken', 'stable']]
        with patch.object(flaky.ci, 'harness_run', side_effect=[bad, good, good] + [bad]*3 + [good]*3) as run:
            results = list(flaky.repeat(rows))
        self.assertEqual(9, run.call_count)
        output.assert_any_call('REGRESSION_FAILURE: mixed attempt=1', file=sys.stderr)
        self.assertEqual([('mixed', 'FLAKY', 'FPP'), ('broken', 'FAILED', 'FFF'),
                          ('stable', 'PASSED', 'PPP')], results)


if __name__ == '__main__':
    unittest.main()
