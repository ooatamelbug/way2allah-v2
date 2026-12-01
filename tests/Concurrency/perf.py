#!/usr/bin/env python3
"""Performance and contention on one disposable engine. Usage: python3 tests/Concurrency/perf.py <my57|maria> <phase4|phase5>

solo       — median of 3 fresh runs: action duration (ms), lock hold (first locking statement → commit), statements on
             `main` (queries), peak memory;
contention — the maximum operation paused 2 s with all its locks held (at its first plain read); unrelated operations
             start 0.5 s later: their latency shows what it blocks. An operation sharing its rows waits until the commit."""
import json
import os
import statistics
import sys
import time

HERE = os.path.dirname(os.path.abspath(__file__))
if len(sys.argv) != 3 or sys.argv[1] not in ('my57', 'maria') or sys.argv[2] not in ('phase4', 'phase5', 'phase6b'):
    sys.exit(__doc__)
os.environ['W2A_CONC_ENGINE'] = sys.argv[1]
sys.path.insert(0, os.path.join(HERE, 'lib'))
from conc import *  # noqa: E402,F401,F403


def ok(p):
    r = done(p)
    assert r['ok'], r
    return r


def mirrors(k, tag):
    return [{'link': f'{U}{tag}-{i}.mp4', 'comment': f'c{i}', 'linksize_mb': '1', 'vedio': i % 2} for i in range(k)]


def solo(cases, fixture):
    out = {}
    for name, (op, make) in cases.items():
        runs = []
        for i in range(3):
            reset(fixture)
            runs.append(ok(start(op, make(i))))
        out[name] = {'ms': statistics.median(r['ms'] for r in runs), 'lock_hold_ms': statistics.median(r['lock_hold_ms'] or 0 for r in runs),
                     'queries': max(r['queries'] for r in runs), 'peak_mb': max(r['peak_mb'] for r in runs), 'attempts': max(r['attempts'] for r in runs)}
    return out


def contention(big, pause, others, fixture):
    out = {}
    for name, (op, args) in others.items():
        reset(fixture)
        b = start(big[0], big[1], pause, 2)
        time.sleep(0.5)
        other = ok(start(op, args))
        rb = ok(b)
        out[name] = {'latency_ms': other['ms'], 'max_operation_ms': rb['ms']}
    return out


if sys.argv[2] == 'phase4':
    create = lambda add, k: lambda i: {'author': 7, 'title': 'قياس', 'link': f'{U}perf-{i}.mp4', 'additional': add, 'mirrors': mirrors(k, f'p{i}')}  # noqa: E731
    result = {
        'solo_median': solo({
            'single, no mirrors': ('create-author', create([], 0)),
            'single, 10 mirrors': ('create-author', create([], 10)),
            '3 authors x 2 mirrors': ('create-author', create([8, 9], 2)),
            'maximum: 11 materials x 10 mirrors': ('create-author', create(list(range(20, 30)), 10)),
        }, 'p4'),
        'contention_while_max_creation_holds_locks_2s': contention(
            ('create-author', {'author': 7, 'title': 'قياس', 'link': U + 'big.mp4', 'additional': list(range(20, 30)), 'mirrors': mirrors(10, 'big')}),
            ALL_AUTHORS_LOCKED, {
                'unrelated mirror add (author 9)': ('mirror-add', {'item': 301, 'link': U + 'other.mp4'}),
                'unrelated delete (author 8, series 41)': ('delete', {'item': 202}),
                'unrelated single creation (author 9)': ('create-author', {'author': 9, 'title': 'أخرى', 'link': U + 'other-mat.mp4', 'mirrors': mirrors(1, 'o')}),
                'overlapping mirror add (author 7, held)': ('mirror-add', {'item': 101, 'link': U + 'overlap.mp4'}),
            }, 'p4'),
    }
elif sys.argv[2] == 'phase5':
    fam = lambda item, targets: lambda i: {'item': item, 'targets': targets, 'link': f'{U}perf-{i}.mp4', 'comment': 'c', 'linksize_mb': '1'}  # noqa: E731
    result = {
        'solo_median': solo({
            'single path (one material)': ('mirror-add', lambda i: {'item': 501, 'link': f'{U}perf-{i}.mp4'}),
            'family path, 1 target': ('family-mirror', fam(501, [502])),
            'family path, 3 targets': ('family-mirror', fam(501, [501, 502, 503])),
            'maximum: 11 targets': ('family-mirror', fam(601, list(range(601, 612)))),
        }, 'p5'),
        'contention_while_max_bulk_holds_locks_2s': contention(
            ('family-mirror', {'item': 601, 'targets': list(range(601, 612)), 'link': U + 'big.mp4'}),
            DUP_CHECK, {
                'unrelated mirror add (author 9, material 301)': ('mirror-add', {'item': 301, 'link': U + 'other.mp4'}),
                'unrelated delete (author 8, series 41)': ('delete', {'item': 202}),
                'unrelated multi-author creation (authors 8 + 9, new family)': ('create-author', {'author': 9, 'title': 'أخرى', 'link': U + 'o.mp4', 'additional': [8], 'mirrors': mirrors(1, 'o')}),
                'other family bulk (family 1)': ('family-mirror', {'item': 501, 'targets': [501, 502, 503], 'link': U + 'o2.mp4'}),
                'overlapping single add (material 602, held)': ('mirror-add', {'item': 602, 'link': U + 'overlap.mp4'}),
                'overlapping author (20) on another material': ('create-author', {'author': 20, 'title': 'أخرى', 'link': U + 'o3.mp4', 'mirrors': mirrors(1, 'q')}),
            }, 'p5'),
    }
if sys.argv[2] == 'phase6b':
    def reviewed(item, scope, targets=()):
        r = ok(start('bulk-review', {'item': item, 'scope': scope, 'targets': list(targets)}))
        return r['result']

    def deletion(item, scope, targets=()):
        out = []
        for i in range(3):
            reset('p5')
            payload = reviewed(item, scope, targets)
            out.append(ok(start('bulk-execute', {'payload': payload})))
        return {'ms': statistics.median(r['ms'] for r in out), 'lock_hold_ms': statistics.median(r['lock_hold_ms'] or 0 for r in out),
                'queries': max(r['queries'] for r in out), 'peak_mb': max(r['peak_mb'] for r in out)}

    single = []
    for i in range(3):
        reset('p5')
        single.append(ok(start('delete', {'item': 502})))
    solo_6b = {'single delete (one family member)': {'ms': statistics.median(r['ms'] for r in single), 'lock_hold_ms': statistics.median(r['lock_hold_ms'] or 0 for r in single),
                                                     'queries': max(r['queries'] for r in single)},
               'bulk, 1 target': deletion(501, 'selected', [502]),
               'bulk, 3 targets (whole family 1)': deletion(501, 'family'),
               'maximum: 11 targets (whole family 2)': deletion(601, 'family')}
    cont = {}
    for name, (op, args) in {
        'unrelated mirror add (author 9, material 301)': ('mirror-add', {'item': 301, 'link': U + 'other.mp4'}),
        'unrelated delete (author 8, series 41)': ('delete', {'item': 202}),
        'unrelated multi-author creation (authors 8 + 9)': ('create-author', {'author': 9, 'title': 'أخرى', 'link': U + 'o.mp4', 'additional': [8]}),
        'overlapping: mirror add on a held member (602)': ('mirror-add', {'item': 602, 'link': U + 'overlap.mp4'}),
    }.items():
        reset('p5')
        payload = reviewed(601, 'family')
        b = start('bulk-execute', {'payload': payload}, r'^select khid, count\(\*\) as n from nuke_islamic_mirror where khid in', 2)
        time.sleep(0.5)
        other = done(start(op, args))
        rb = ok(b)
        cont[name] = {'latency_ms': other['ms'], 'ok': other['ok'], 'error': (other.get('error') or '')[:80], 'max_deletion_ms': rb['ms']}
    result = {'solo_median': solo_6b, 'contention_while_max_deletion_holds_locks_2s': cont}
print(json.dumps({'engine': sys.argv[1], 'suite': sys.argv[2], **result}, ensure_ascii=False))
