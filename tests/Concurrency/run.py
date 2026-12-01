#!/usr/bin/env python3
"""Runs one concurrency suite against one disposable engine and prints one JSON line per scenario, then a summary.

    python3 tests/Concurrency/run.py <my57|maria> <suite> [scenario ...]

Suites live in scenarios/<suite>.py; each defines FIXTURE (and optionally LARGE, used with W2A_CONC_LARGE=1) and
SCEN (name -> function returning a verdict). The database is reset to the suite's fixture before every scenario."""
import importlib.util
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
if len(sys.argv) < 3 or sys.argv[1] not in ('my57', 'maria'):
    sys.exit(__doc__)
os.environ['W2A_CONC_ENGINE'] = sys.argv[1]
sys.path.insert(0, os.path.join(HERE, 'lib'))
import conc  # noqa: E402  (reads the engine from the environment)

spec = importlib.util.spec_from_file_location('suite', os.path.join(HERE, 'scenarios', sys.argv[2] + '.py'))
suite = importlib.util.module_from_spec(spec)
spec.loader.exec_module(suite)
only = sys.argv[3:]
# W2A_CONC_LARGE=1: the suite's large fixture (the restored Phase 1B / 1C matrices: p1L, about 105k materials).
fixture = getattr(suite, 'LARGE', None) if os.environ.get('W2A_CONC_LARGE') == '1' else None
fixture = fixture or getattr(suite, 'FIXTURE', 'p4')
results = {}
for name, fn in suite.SCEN.items():
    if only and name not in only:
        continue
    conc.reset(fixture)
    try:
        results[name] = fn()
    except Exception as e:  # a harness failure is a failed scenario, never a pass
        results[name] = {'pass': False, 'harness_error': repr(e)[:400]}
    print(json.dumps({name: results[name]}, ensure_ascii=False), flush=True)
version = conc.q('select version() v')[0]['v']
snapshot = None
if sys.argv[1] == 'maria':
    snapshot = conc.q('select @@global.innodb_snapshot_isolation s')[0]['s']
print(json.dumps({'summary': {k: v['pass'] for k, v in results.items()}, 'engine': sys.argv[1], 'version': version,
                  'snapshot_isolation': snapshot, 'suite': sys.argv[2], 'fixture': fixture}))
