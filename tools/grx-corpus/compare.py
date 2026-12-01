#!/usr/bin/env python3
"""Compares two GRX corpus runs (corpus.php): python3 compare.py <baseline-prefix> <candidate-prefix>
A prefix matches its shard files (<prefix>-0.jsonl, <prefix>-1.jsonl, …). Prints one JSON summary: exports per kind,
body / header / status differences (with the first keys), structural failures and determinism of each run, and a
SHA-256 manifest digest of each run (sorted key + body hash), so a later run can be compared with this one."""
import glob
import hashlib
import json
import sys


def load(prefix):
    out = {}
    for f in sorted(glob.glob(prefix + '-*.jsonl')):
        for line in open(f):
            r = json.loads(line)
            out[r['k']] = r
    return out


def digest(run):
    return hashlib.sha256(''.join(f"{k} {run[k]['sha']} {run[k]['disposition']}\n" for k in sorted(run)).encode()).hexdigest()


base, cand = load(sys.argv[1]), load(sys.argv[2])
keys = sorted(set(base) | set(cand))
diff = lambda field: [k for k in keys if k in base and k in cand and base[k][field] != cand[k][field]]  # noqa: E731
summary = {
    'exports': {'whole': sum(k.startswith('s:') for k in cand), 'category': sum(k.startswith('c:') for k in cand), 'total': len(cand)},
    'only_in_baseline': [k for k in keys if k not in cand][:10], 'only_in_candidate': [k for k in keys if k not in base][:10],
    'body_differences': len(diff('sha')), 'first_body_differences': diff('sha')[:10],
    'header_differences': len(diff('disposition')) + len(diff('type')), 'status_differences': len(diff('status')),
    'non_200': {'baseline': sum(r['status'] != 200 for r in base.values()), 'candidate': sum(r['status'] != 200 for r in cand.values())},
    'structural_failures': {name: {c: sum(not r['struct'][c] for r in run.values()) for c in next(iter(run.values()))['struct']} for name, run in (('baseline', base), ('candidate', cand))},
    'not_deterministic': {'baseline': sum(not r['same_twice'] for r in base.values()), 'candidate': sum(not r['same_twice'] for r in cand.values())},
    'records': sum(r['records'] for r in cand.values()),
    'manifest_sha256': {'baseline': digest(base), 'candidate': digest(cand)},
}
print(json.dumps(summary, ensure_ascii=False, indent=1))
