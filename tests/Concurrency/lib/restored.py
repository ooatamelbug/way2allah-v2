"""Shared helpers of the restored Phase 1 / 1B / 1C / 3 matrices (final verification; RESTORATION.md). Reconstructed
from the design records §18.6, §19.7, §20.7 and §22.7: the first operation is paused INSIDE its transaction, holding
every lock it has taken (the protocol takes all of them before its first write), and the second starts 1 s later.
`waited` is the peak number of InnoDB transactions in LOCK WAIT (information_schema.innodb_trx) — the proof that the
second really collided with the first. A forced deadlock is proven by InnoDB's LATEST DETECTED DEADLOCK record
changing, plus the victim's attempts."""
import os
import time

from conc import *  # noqa: F401,F403
from conc import blocker, done, latest_deadlock, n, q, start, waits, verdict, HEAVY

LARGE = os.environ.get('W2A_CONC_LARGE') == '1'
# The protocol takes every lock before its first write: pausing there holds all of them.
FIRST_WRITE = r'^(update|delete from|insert into) '
# A blocker heavier than the victim, so InnoDB rolls the victim back (it picks the lighter transaction). With the
# large fixture an action may hold thousands of row locks, so the blocker writes 20,000 undo records instead of 400.
# Generated from information_schema (no InnoDB row is read, so the blocker takes no lock beyond its own two).
HEAVY_BIG = "insert into nuke_islamic_logs (aid, module, action, mytime) select 'conc', 'conc', 'heavy', 1 from information_schema.columns a, information_schema.columns b limit 20000"


def heavy():
    return HEAVY_BIG if LARGE else HEAVY


def pair(first, second, pause=FIRST_WRITE, secs=3, delay=1.0, auth='all'):
    """first = (op, args); second = (op, args). Returns (first result, second result, peak lock waits)."""
    x = start(first[0], first[1], pause, secs)
    y = start(second[0], second[1], delay=delay, auth=auth)
    peak = waits([x, y], 30.0 if LARGE else 15.0)
    return done(x), done(y), peak


def forced(block_first, block_then, victim, hold=2.0):
    """A raw transaction locks `block_first`, waits, then requests `block_then`; the victim (op, args) starts 1 s
    later and takes `block_then` first and `block_first` second — a real deadlock, InnoDB chooses the victim."""
    before = latest_deadlock()
    b = blocker(hold, block_first + ';' + heavy(), block_then)   # its first lock before the weight, so the order is certain
    time.sleep(1.0)
    y = start(victim[0], victim[1])
    peak = waits([b, y], 30.0)
    rb, ry = done(b), done(y)
    after = latest_deadlock()
    return rb, ry, peak, after != '' and after != before


def items(sql):
    return [int(r['id']) for r in q(sql)]


def weights(ids):
    return {int(r['id']): int(r['weight']) for r in q('select id, weight from nuke_islamic_khotab where id in (' + ','.join(map(str, ids)) + ')')} if ids else {}


def group_of(item):
    return n(f'select group_id n from nuke_islamic_khotab where id = {item}')


def exists(table, id_):
    return n(f'select count(*) n from {table} where id = {id_}') == 1


def audits(action, entity_type=None, entity_id=None):
    w = f"action = '{action}'" + (f" and entity_type = '{entity_type}'" if entity_type else '') + (f' and entity_id = {entity_id}' if entity_id is not None else '')
    return n(f'select count(*) n from admin_audit_log where {w}')


def strict(ok, *runs, **more):
    return verdict(ok, *runs, strict_containers=True, **more)
