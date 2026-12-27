"""Summarize minute samples without interpolating outages, missing services or counter resets."""
import argparse
import datetime as dt
import json
from collections import defaultdict
from math import ceil
from zoneinfo import ZoneInfo

MSK = ZoneInfo('Europe/Moscow')


def local(ts):
    return dt.datetime.fromtimestamp(ts, MSK)


def backup_window(value):
    start, end = (dt.datetime.fromisoformat(x) for x in value.split('/'))
    if not start.tzinfo or not end.tzinfo or start >= end:
        raise ValueError('use start/end with explicit UTC offsets')
    return start.timestamp(), end.timestamp()


def measure(a, b, windows):
    elapsed = b['ts'] - a['ts']
    if not 30 <= elapsed <= 90 or 'cpu' not in a or 'cpu' not in b:
        return None
    ticks = [y-x for x, y in zip(a['cpu'], b['cpu'])]
    total = sum(ticks)
    if total <= 0 or min(ticks) < 0:
        return None
    values = {'host_busy_pct': 100 * (total-ticks[3]-ticks[4])/total,
              'iowait_pct': 100 * ticks[4]/total}
    for key in ('pswpin', 'pswpout'):
        if b[key] >= a[key]:
            values[key+'_pages'] = b[key]-a[key]
    for role, (cid, cpu, memory) in b['services'].items():
        previous = a['services'].get(role)
        if previous and previous[0] == cid and previous[1] <= cpu:
            values[role+'_core_pct'] = (cpu-previous[1]) / (elapsed*1e7)
        values[role+'_MiB'] = memory / 2**20
    old, new = a.get('sql'), b.get('sql')
    same_db = 'db_core_pct' in values and old and new and new['Uptime'] > old['Uptime']
    if same_db:
        for field in ('Questions', 'Com_begin', 'Innodb_buffer_pool_reads', 'Innodb_buffer_pool_read_requests',
                      'Innodb_data_reads', 'Innodb_data_writes', 'Slow_queries'):
            if field in new and field in old and new[field] >= old[field]:
                values[field+'_s'] = (new[field] - old[field])/elapsed
    if any(a['ts'] < end and b['ts'] > start for start, end in windows):
        group = 'backup'
    elif not same_db or 'jobs-worker_core_pct' not in values or 'jobs-scheduler_core_pct' not in values:
        group = 'unclassified'
    elif local(a['ts']).hour != local(b['ts']).hour:
        group = 'hour_boundary'
    elif old['active'] or new['active'] or old['lastEvent'] != new['lastEvent']:
        group = 'queue_activity'
    else:
        group = 'queue_idle'
    return group, values


def summary(samples, windows):
    metrics = defaultdict(lambda: defaultdict(list))
    valid = [s for s in samples if 'cpu' in s]
    gaps = 0
    covered = 0
    for a, b in zip(samples, samples[1:]):
        interval = measure(a, b, windows)
        if interval is None:
            gaps += 1
            continue
        covered += b['ts'] - a['ts']
        group, values = interval
        for key, value in values.items():
            metrics[group][key].append(value)
    def describe(series):
        ordered = sorted(series)
        stats = {f'p{q}': round(ordered[ceil(q*len(series)/100)-1], 3) for q in (50, 95, 100)}
        return {'n': len(series), **stats}
    return {
        'from': local(samples[0]['ts']).isoformat(), 'to': local(samples[-1]['ts']).isoformat(),
        'samples': len(samples), 'covered_seconds': round(covered), 'skipped_intervals': gaps,
        'missing_host': len(samples)-len(valid), 'missing_sql': sum('sql' not in s for s in samples),
        'minimum_available_MiB': min((s['MemAvailable']/1024 for s in valid), default=None),
        'minimum_swap_free_MiB': min((s['SwapFree']/1024 for s in valid), default=None),
        'groups': {group: {k: describe(v) for k, v in data.items()} for group, data in metrics.items()},
    }


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('input', type=argparse.FileType('r'))
    parser.add_argument('--backup', action='append', type=backup_window, default=[])
    args = parser.parse_args()
    records = [json.loads(line) for line in args.input if line.strip()]
    if not records:
        parser.error('no samples yet')
    print(json.dumps(summary(records, args.backup), indent=2))
