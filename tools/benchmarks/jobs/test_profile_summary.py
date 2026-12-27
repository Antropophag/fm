import unittest
from profile_summary import backup_window, summary


def sample(t, service='db1'):
    return {'ts': t, 'cpu': [t, 0, 0, 8*t, t, 0, 0, 0], 'MemAvailable': 2048,
            'SwapFree': 1024, 'pswpin': t, 'pswpout': 0,
            'services': {name: [service, t*100000000, 1048576]
                         for name in ('db', 'jobs-worker', 'jobs-scheduler')},
            'sql': {'Uptime': t, 'Questions': t*25, 'lastEvent': 1, 'active': []}}


class ProfileTest(unittest.TestCase):
    def test_idle(self):
        data = summary([sample(60), sample(120)], [])['groups']['queue_idle']
        for field, expected in [('Questions_s', 25), ('host_busy_pct', 10), ('iowait_pct', 10),
                                ('db_core_pct', 10), ('pswpin_pages', 60)]:
            self.assertEqual(expected, data[field]['p95'])
        self.assertNotIn('jobs-mail_core_pct', data)

    def test_missing_and_restarts(self):
        data = summary([sample(60), {'ts': 120, 'error': 'TimeoutError'}, sample(180),
                        sample(900), sample(960, 'db2')], [])
        self.assertEqual((3, 60), (data['skipped_intervals'], data['covered_seconds']))
        self.assertNotIn('Questions_s', data['groups']['unclassified'])
        offline = sample(120)
        del offline['sql']
        self.assertNotIn('queue_idle', summary([sample(60), offline], [])['groups'])

    def test_activity(self):
        for key, value in [('lastEvent', 2), ('active', [['workforce.sync']])]:
            busy = sample(120)
            busy['sql'][key] = value
            self.assertIn('queue_activity', summary([sample(60), busy], [])['groups'])
        pair = [sample(3590), sample(3650)]
        self.assertIn('hour_boundary', summary(pair, [])['groups'])
        window = backup_window('1970-01-01T04:00:00+03:00/1970-01-01T04:05:00+03:00')
        self.assertIn('backup', summary(pair, [window])['groups'])


if __name__ == '__main__':
    unittest.main()
