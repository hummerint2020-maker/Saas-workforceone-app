"""Runs a "saved whole or not at all" lab (tests/atomic_lab.php) and checks what it says. Used by e2e_leave_atomic.py and e2e_money_atomic.py."""
import json, os, subprocess, tempfile

from e2e_support import HERE, S, WP, check


def run_lab(name, scenarios, least, twice=()):
    """scenarios: how many ways of saving it has; least: the fewest tries; twice: the ones with two transactions. @return the report of each"""
    with tempfile.TemporaryFile() as out:   # a file, not a pipe: it ends by killing itself
        subprocess.run(WP + ['eval-file', os.path.join(HERE, name)], stdout=out, stderr=subprocess.DEVNULL, env={**os.environ, 'S': S}, timeout=900)
        out.seek(0)
        lines = out.read().decode('utf-8', 'replace').splitlines()
    lab = [json.loads(x) for x in lines if x.startswith('{')]
    tries = sum(r['tries'] for r in lab)
    check('the lab ran to its end (%d ways of saving, %d tries)' % (len(lab), tries), 'LAB DONE' in lines and len(lab) == scenarios and tries >= least and not [x for x in lines if 'LAB ERROR' in x or 'LAB STOPPED' in x],
          [len(lab), tries] + [x[:300] for x in lines if not x.startswith('{')][:4])
    for r in lab:
        # One transaction, or one statement by itself; the answer of a COMMIT that got none is looked up where it can be.
        whole = r['starts'] == r['commits'] and r['starts'] == (2 if r['name'] in twice else (1 if r['starts'] else 0))
        fine = not r['failures'] and r['changed'] and whole and not r['ddl'] and r['files'] and r['wp'] is True and not r['rules'] and not r['missing']
        check('%s: %d tries, all of it or nothing' % (r['name'], r['tries']), fine, {k: r[k] for k in ('failures', 'bad', 'changed', 'starts', 'commits', 'ddl', 'files', 'wp', 'rules', 'missing', 'answer')})
    return lab
