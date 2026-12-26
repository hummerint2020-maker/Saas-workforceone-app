#!/usr/bin/env python3
"""The provisioning agent (tools/agent/wfo-agent.php) against a fake HQ over real HTTPS, with a fake new_company.sh.

No server needed: a test CA signs a certificate for 127.0.0.1, the fake HQ answers like wfo-hq's agent endpoints, and
the fake site script counts how often it runs for each slug. The agent is stopped (SIGKILL) at the points of the
recovery table; the rule checked everywhere: the site script never runs twice for one company.

    python3 tests/e2e_agent.py
"""
import json
import urllib.parse
import os, shutil, signal, ssl, subprocess, sys, tempfile, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
AGENT = os.path.join(ROOT, 'tools', 'agent', 'wfo-agent.php')
T = tempfile.mkdtemp(prefix='wfo-agent-test-')
TOKEN = 'wfoa_' + 'A' * 43
KEY = 'K' * 42 + 'A'
failures = 0
checks = 0


def check(ok, what):
    global failures, checks
    checks += 1
    print(('  ok   ' if ok else '  FAIL ') + what)
    if not ok:
        failures += 1


def sh(*cmd):
    subprocess.run(cmd, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


# --- certificates -----------------------------------------------------------------------------------------------
sh('openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', T + '/ca.key', '-out', T + '/ca.pem', '-days', '2', '-subj', '/CN=wfo test CA')
sh('openssl', 'req', '-newkey', 'rsa:2048', '-nodes', '-keyout', T + '/hq.key', '-out', T + '/hq.csr', '-subj', '/CN=127.0.0.1')
open(T + '/ext.cnf', 'w').write('subjectAltName=IP:127.0.0.1,DNS:localhost\n')
sh('openssl', 'x509', '-req', '-in', T + '/hq.csr', '-CA', T + '/ca.pem', '-CAkey', T + '/ca.key', '-CAcreateserial', '-out', T + '/hq.pem', '-days', '2', '-extfile', T + '/ext.cnf')
sh('openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', T + '/other.key', '-out', T + '/other.pem', '-days', '2', '-subj', '/CN=other CA')


# --- fake HQ ----------------------------------------------------------------------------------------------------
class HQ:
    lock = threading.Lock()
    jobs = {}           # id -> dict(status, payload, claim, trace, started, result)
    results = []        # (id, body)
    off = False
    drop_results = 0    # answer 503 to this many results
    renew_status = None  # force an answer to renews
    next_id = 100
    polled = []         # the types asked for, per poll
    claim_type = None   # answer claims with this type instead of the job's


def add_job(slug, name=None, email=None, type_='create', payload=None):
    with HQ.lock:
        HQ.next_id += 1
        if payload is None:
            payload = {'slug': slug} if type_ == 'resend_invite' else {'slug': slug, 'name': name or ('Company ' + slug), 'admin_email': email or (slug + '@example.com'), 'plan_code': 'basic'}
        HQ.jobs[HQ.next_id] = {'status': 'queued', 'type': type_, 'payload': payload,
                               'claim': None, 'trace': None, 'started': False, 'result': None, 'claims': 0}
        return HQ.next_id


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def answer(self, status, body):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def auth(self):
        if self.headers.get('Authorization') != 'Bearer ' + TOKEN:
            self.answer(401, {'code': 'unauthorized'})
            return False
        if HQ.off:
            self.answer(503, {'code': 'provisioning_off'})
            return False
        return True

    def do_GET(self):
        if not self.auth():
            return
        if self.path.startswith('/wp-json/wfo-hq/v1/agent/jobs'):
            types = urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query).get('types', ['create'])[0].split(',')
            with HQ.lock:
                queued = [i for i, j in sorted(HQ.jobs.items()) if j['status'] == 'queued' and j['type'] in types]
                HQ.polled.append(types)
            self.answer(200, {'api': 1, 'jobs': [{'id': queued[0], 'type': HQ.jobs[queued[0]]['type'], 'queued_at': 'x'}] if queued else []})
        else:
            self.answer(404, {'code': 'no_route'})

    def do_POST(self):
        if not self.auth():
            return
        body = json.loads(self.rfile.read(int(self.headers.get('Content-Length', 0))) or b'{}')
        parts = self.path.split('/')
        try:
            jid, action = int(parts[-2]), parts[-1]
        except ValueError:
            return self.answer(404, {'code': 'no_route'})
        with HQ.lock:
            job = HQ.jobs.get(jid)
            if job is None:
                return self.answer(404, {'code': 'job_not_found'})
            if action == 'claim':
                if job['status'] != 'queued':
                    return self.answer(409, {'code': 'job_taken'})
                job['status'], job['claims'] = 'claimed', job['claims'] + 1
                job['claim'], job['trace'] = 'claim-%d-%d' % (jid, job['claims']), ('%032x' % (jid * 1000 + job['claims']))
                answer = {'api': 1, 'job': {'id': jid, 'type': HQ.claim_type or job['type']}, 'claim_token': job['claim'], 'trace_id': job['trace'],
                          'claim_expires_at': 'x', 'renew_every': 300, 'payload': job['payload']}
                if job['type'] == 'create':
                    answer['licence'] = {'key': KEY, 'prefix': KEY[:8]}
                return self.answer(200, answer)
            own = body.get('claim_token') == job['claim'] and body.get('trace_id') == job['trace']
            if action == 'renew':
                if HQ.renew_status:
                    return self.answer(HQ.renew_status, {'code': 'claim_lost'})
                if not own or job['status'] not in ('claimed', 'running'):
                    return self.answer(409, {'code': 'claim_lost'})
                job['status'], job['started'] = 'running', True
                return self.answer(200, {'api': 1, 'claim_expires_at': 'x'})
            if action == 'result':
                HQ.results.append((jid, body))
                if HQ.drop_results > 0:
                    HQ.drop_results -= 1
                    return self.answer(503, {'code': 'unavailable'})
                if not own:
                    return self.answer(409, {'code': 'claim_lost'})
                fingerprint = (body.get('result_code'), body.get('failed_step'), body.get('site_url'))
                if job['result'] is not None:
                    return self.answer(200, {'api': 1, 'accepted': True, 'repeat': True}) if job['result'] == fingerprint else self.answer(409, {'code': 'result_conflict'})
                job['result'], job['status'] = fingerprint, 'done'
                return self.answer(200, {'api': 1, 'accepted': True, 'repeat': False})
        self.answer(404, {'code': 'no_route'})


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.load_cert_chain(T + '/hq.pem', T + '/hq.key')
server.socket = ctx.wrap_socket(server.socket, server_side=True)
PORT = server.server_address[1]
threading.Thread(target=server.serve_forever, daemon=True).start()

# --- fake server tools ------------------------------------------------------------------------------------------
for d in ('state', 'runs', 'behaviour', 'creds', 'home', 'mysql', 'nginx'):
    os.makedirs(os.path.join(T, d), exist_ok=True)
open(T + '/plugin.zip', 'w').write('zip')
FAKE = T + '/new_company.sh'
open(FAKE, 'w').write(r'''#!/bin/bash
# Fake new_company.sh: records its run, writes progress like the real one, obeys behaviour/<slug>.
set -u
SLUG='' PROGRESS='' KEYFILE=''
while [[ $# -gt 0 ]]; do case "$1" in --slug) SLUG=$2;; --progress-file) PROGRESS=$2;; --license-key-file) KEYFILE=$2;; esac; shift 2; done
T=__T__
echo run >> "$T/runs/$SLUG"
B="$T/behaviour/$SLUG"; FAIL_AT=''; SLEEP_AT=''; CERT=ok; HQV=connected
[[ -f $B ]] && source "$B"
[[ $(cat "$KEYFILE") == __KEY__ ]] || { echo "bad key" >&2; exit 3; }
mkdir -p "$T/home/wfo-$SLUG"
for s in preflight credentials site database wordpress private_dir hq_config plugin lockdown first_check cron certificate private_check uploads_check; do
  echo "step=$s" >> "$PROGRESS"
  [[ $s == "$FAIL_AT" ]] && { echo "failed at $s"; exit 1; }
  [[ $s == "$SLEEP_AT" ]] && sleep 6
done
printf 'cert=%s\nprivate=ok\nuploads_php=blocked\nhq=%s\ndone=1\n' "$CERT" "$HQV" >> "$PROGRESS"
'''.replace('__T__', T).replace('__KEY__', KEY))
SUDO = T + '/sudo'
open(SUDO, 'w').write('#!/bin/bash\n# Fake sudo: drops "-u user -H --" and runs the rest.\nwhile [[ $1 != -- ]]; do shift; done; shift; exec "$@"\n')
WP = T + '/wp'
open(WP, 'w').write(r'''#!/bin/bash
# Fake WP-CLI for invite.php: records the run and answers as behaviour/invite-<slug> says.
T=__T__
for a in "$@"; do [[ $a == --path=* ]] && P=${a#--path=}; done
SLUG=$(basename "$(dirname "$(dirname "$P")")"); SLUG=${SLUG#wfo-}
[[ -n ${WP_CLI_CONFIG_PATH:-} && $* == *--skip-packages* ]] || { echo "WP-CLI config not switched off"; exit 9; }
echo run >> "$T/runs/invite-$SLUG"
INVITE=ok; INVITE_SLEEP=0; EXIT=0; EXTRA=''
[[ -f $T/behaviour/invite-$SLUG ]] && source "$T/behaviour/invite-$SLUG"
sleep "$INVITE_SLEEP"
NONCE=${@: -1}
echo "result=$INVITE $NONCE"
[[ -n $EXTRA ]] && echo "$EXTRA"
exit $EXIT
'''.replace('__T__', T))
for f in (SUDO, WP):
    os.chmod(f, 0o755)


def make_site(slug):
    d = os.path.join(T, 'home', 'wfo-' + slug, 'htdocs', slug + '.wfo.example.com')
    os.makedirs(d, exist_ok=True)
    open(os.path.join(d, 'wp-config.php'), 'w').write('<?php')


CHECK = T + '/check_site.py'
open(CHECK, 'w').write('''import sys, os, time
T = %r
if os.path.exists(T + '/check_sleep'):
    open(T + '/check_log', 'a').write('start %%f\\n' %% time.time())
    time.sleep(3)
    open(T + '/check_log', 'a').write('end %%f\\n' %% time.time())
sys.exit(int(open(T + '/check_exit').read()) if os.path.exists(T + '/check_exit') else 0)
''' % T)


def config(**over):
    values = {'hq_url': 'https://127.0.0.1:%d' % PORT, 'agent_token': TOKEN, 'base_domain': 'wfo.example.com', 'plugin_zip': T + '/plugin.zip',
              'ca_file': T + '/ca.pem', 'state_dir': T + '/state', 'log_file': T + '/agent.log', 'lock_file': T + '/agent.lock',
              'new_company_script': FAKE, 'check_site_script': CHECK, 'creds_dir': T + '/creds', 'home_root': T + '/home',
              'mysql_datadir': T + '/mysql', 'nginx_dir': T + '/nginx', 'operator_email': 'op@wfo.example.com', 'renew_every': '1',
              'max_create_per_hour': '100', 'max_create_per_day': '100',
              'python': sys.executable, 'sudo': SUDO, 'wp': WP}
    values.update(over)
    path = T + '/agent.conf'
    with open(path, 'w') as f:
        f.write(''.join('%s = "%s"\n' % (k, v) for k, v in values.items() if v is not None))
    os.chmod(path, 0o600)
    return path


def agent(cfg=None, wait=True):
    cmd = ['php', AGENT, '--config', cfg or config()]
    if not wait:
        return subprocess.Popen(cmd, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    return subprocess.run(cmd, capture_output=True, text=True, timeout=120).returncode


def runs(slug):
    p = os.path.join(T, 'runs', slug)
    return len(open(p).read().split()) if os.path.exists(p) else 0


def result_of(jid):
    found = [b for i, b in HQ.results if i == jid]
    return found[-1] if found else {}


def state_of(jid):
    p = os.path.join(T, 'state', 'jobs', '%d.json' % jid)
    return json.load(open(p)) if os.path.exists(p) else None


def progress_has(jid, line):
    p = os.path.join(T, 'state', 'jobs', '%d.progress' % jid)
    return os.path.exists(p) and line in open(p).read().split()


print('agent')
config()

# Config refusals.
bad = config()
os.chmod(bad, 0o644)
check(agent(bad) == 78, 'a config file others can read is refused (78)')
check(agent(config(hq_url='http://127.0.0.1:%d' % PORT)) == 78, 'an http:// HQ address is refused (78)')
check(agent(config(agent_token='nope')) == 78, 'a malformed token is refused (78)')
check(agent(config(admin_user='--require=x')) == 78, 'an admin login that looks like an option is refused (78)')

# Provisioning off, then the happy path.
HQ.off = True
j = add_job('acme')
check(agent() == 0 and HQ.jobs[j]['status'] == 'queued', 'provisioning off: nothing is claimed')
HQ.off = False
check(agent(config(ca_file=T + '/other.pem')) == 2 and HQ.jobs[j]['status'] == 'queued', 'a certificate from another CA: HQ not reachable (2), nothing claimed')
check(agent() == 0, 'happy path: exit 0')
r = result_of(j)
check(r.get('result_code') == 'ok' and r.get('site_url') == 'https://acme.wfo.example.com' and r.get('trace_id') == HQ.jobs[j]['trace'], 'result ok with the site address and the trace id')
check(runs('acme') == 1, 'the site script ran once')
check(not os.path.exists(os.path.join(T, 'state', 'jobs', '%d.key' % j)), 'the licence key file is deleted afterwards')
check(state_of(j)['step'] == 'acknowledged' and oct(os.stat(os.path.join(T, 'state', 'jobs', '%d.json' % j)).st_mode & 0o777) == '0o600', 'state acknowledged, file mode 600')
log = open(T + '/agent.log').read()
check(TOKEN not in log and KEY not in log and 'claim-' not in log, 'no token, key or claim token in the log')
check(agent() == 0 and runs('acme') == 1, 'the next cycle does nothing more')

# Invalid payloads never run anything.
for slug, name in [('bad1', 'Line\nApp: https://evil.tld'), ('bad2', '--rm -rf /'), ('Bad3', 'Upper slug'), ('bad4', 'x' * 101)]:
    jb = add_job(slug, name=name)
    agent()
    check(result_of(jb).get('result_code') == 'invalid_payload' and runs(slug) == 0, 'invalid payload refused without running: ' + slug)
for slug, email in [('bad6', '--exec=`id`|@x.co'), ('bad7', '-x@example.com'), ('bad8', 'a$(id)@example.com')]:
    jb = add_job(slug, email=email)
    agent()
    check(result_of(jb).get('result_code') == 'invalid_payload' and runs(slug) == 0, 'an option-like or shell-like email is refused: ' + email)
jb = add_job('bad5', email='op@wfo.example.com')
agent()
check(result_of(jb).get('result_code') == 'invalid_payload', 'the operator\'s own email as the company email is refused')

# Something already exists: site_exists, nothing runs.
os.makedirs(T + '/home/wfo-taken')
jt = add_job('taken')
agent()
check(result_of(jt).get('result_code') == 'site_exists' and runs('taken') == 0, 'an existing home folder: site_exists, script not run')
open(T + '/creds/taken2.txt', 'w').write('x')
jt2 = add_job('taken2')
agent()
check(result_of(jt2).get('result_code') == 'site_exists' and runs('taken2') == 0, 'an existing logins file: site_exists')

# HQ takes the job back before it starts: nothing runs, the state is dropped.
HQ.renew_status = 409
jl = add_job('lost')
agent()
HQ.renew_status = None
check(runs('lost') == 0 and state_of(jl) is None, 'renew refused before the start: nothing runs, no state left')

# The result is lost on the way: sent again, identical, until HQ takes it; the script ran once.
HQ.drop_results = 2
jr = add_job('resend')
check(agent() == 2, 'result not taken: HQ not reachable (2)')
agent()
check(agent() == 0 and result_of(jr).get('result_code') == 'ok', 'the third send is taken')
sent = [b for i, b in HQ.results if i == jr]
check(len(sent) == 3 and all(b == sent[0] for b in sent), 'the same result body each time')
check(runs('resend') == 1, 'and the script ran once')

# Script failure and failed checks.
open(T + '/behaviour/failing', 'w').write('FAIL_AT=database\n')
jf = add_job('failing')
check(agent() == 1, 'a failure result: exit 1')
check(result_of(jf).get('result_code') == 'script_failed' and result_of(jf).get('failed_step') == 'database', 'script_failed at database')
open(T + '/behaviour/nocert', 'w').write('CERT=failed\n')
jc = add_job('nocert')
agent()
check(result_of(jc).get('result_code') == 'checks_failed' and result_of(jc).get('failed_step') == 'certificate' and result_of(jc).get('site_url'), 'no certificate: checks_failed at certificate, with the site address')
# A plugin build without HQ's signing key (staging): the site is made; only a real HQ failure fails the checks.
open(T + '/behaviour/nokeys', 'w').write('HQV=no_keys\n')
jn = add_job('nokeys')
agent()
check(result_of(jn).get('result_code') == 'ok', 'hq=no_keys (no HQ signing key in the plugin yet): ok')
open(T + '/behaviour/hqfail', 'w').write('HQV=failed\n')
jh = add_job('hqfail')
agent()
check(result_of(jh).get('result_code') == 'checks_failed' and result_of(jh).get('failed_step') == 'first_check', 'hq=failed: checks_failed at first_check')
open(T + '/check_exit', 'w').write('1')
jk = add_job('checkfail')
agent()
os.remove(T + '/check_exit')
check(result_of(jk).get('result_code') == 'checks_failed' and result_of(jk).get('failed_step') == 'check_site', 'check_site.py failing: checks_failed at check_site')

# Agent killed while the script runs, the script goes on: the next cycle waits and reports ok.
open(T + '/behaviour/survive', 'w').write('SLEEP_AT=database\n')
js = add_job('survive')
p = agent(wait=False)
# The script can write its progress before the agent has saved the script's pid, so wait for both ("nopid" below covers
# a kill between the two).
for _ in range(300):
    if progress_has(js, 'step=database') and ((state_of(js) or {}).get('child') or {}).get('pid'):
        break
    time.sleep(0.1)
p.send_signal(signal.SIGKILL)
p.wait()
check(state_of(js)['step'] == 'creating', 'killed mid-script: the state says creating')
rc = agent()
check(result_of(js).get('result_code') == 'ok' and runs('survive') == 1, 'the script finished on its own; the next cycle reports ok; it ran once')

# Agent and script both killed: interrupted at the last step, never run again.
open(T + '/behaviour/dies', 'w').write('SLEEP_AT=database\n')
jd = add_job('dies')
p = agent(wait=False)
# The script can write its progress before the agent has saved the script's pid, so wait for both.
for _ in range(300):
    if progress_has(jd, 'step=database') and ((state_of(jd) or {}).get('child') or {}).get('pid'):
        break
    time.sleep(0.1)
child = state_of(jd)['child']['pid']
p.send_signal(signal.SIGKILL)
os.killpg(child, signal.SIGKILL)
p.wait()
time.sleep(0.3)
agent()
check(result_of(jd).get('result_code') == 'interrupted' and result_of(jd).get('failed_step') == 'database', 'both killed: interrupted at database')
HQ.jobs[jd]['status'] = 'queued'  # even if HQ offered it again, the agent refuses
agent()
check(runs('dies') == 1, 'the script never runs twice for one company')

HQ.jobs[jd]['status'] = 'done'

# Agent killed between starting the script and saving its pid: the next cycle finds the script by its arguments
# (not a "tail -f" of its progress file), waits for it, and reports ok; the script ran once.
ja = add_job('nopid')
with HQ.lock:
    job = HQ.jobs[ja]
    job['status'], job['claims'], job['started'] = 'running', 1, True
    job['claim'], job['trace'] = 'claim-%d-1' % ja, '%032x' % (ja * 1000 + 1)
jobs_dir = os.path.join(T, 'state', 'jobs')
prog = os.path.join(jobs_dir, '%d.progress' % ja)
keyf = os.path.join(jobs_dir, '%d.key' % ja)
open(keyf, 'w').write(KEY + '\n')
now = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())
json.dump({'v': 1, 'job_id': ja, 'type': 'create', 'trace_id': job['trace'], 'claim_token': job['claim'], 'request_id': 'r', 'payload': job['payload'], 'slug': 'nopid',
           'step': 'starting', 'steps': [{'step': s_, 'at': now} for s_ in ('claimed', 'validated', 'resources_checked', 'starting')], 'result': None, 'child': None},
          open(os.path.join(jobs_dir, '%d.json' % ja), 'w'))
open(prog, 'w').close()
decoy = subprocess.Popen(['setsid', 'tail', '-f', prog], stdout=subprocess.DEVNULL)
open(T + '/behaviour/nopid', 'w').write('SLEEP_AT=database\n')
script = subprocess.Popen(['setsid', 'bash', FAKE, '--slug', 'nopid', '--license-key-file', keyf, '--progress-file', prog], stdout=subprocess.DEVNULL)
time.sleep(0.5)
agent()
decoy.kill()
script.wait()
check(result_of(ja).get('result_code') == 'ok' and runs('nopid') == 1 and state_of(ja)['child']['pid'] == script.pid,
      'killed before the pid was saved: the script is found by its arguments, waited for, ok, run once')

# Agent killed while check_site.py runs: the next cycle lets the old checks end before it runs them again.
open(T + '/check_sleep', 'w').write('1')
jq = add_job('checkkill')
p = agent(wait=False)
# The checks can write their first line before the agent has saved their pid, so wait for both.
for _ in range(200):
    if ((state_of(jq) or {}).get('check_child') or {}).get('pid') and os.path.exists(T + '/check_log'):
        break
    time.sleep(0.1)
p.send_signal(signal.SIGKILL)
p.wait()
agent()
os.remove(T + '/check_sleep')
marks = [line.split() for line in open(T + '/check_log').read().split('\n') if line]
check(result_of(jq).get('result_code') == 'ok' and [m[0] for m in marks] == ['start', 'end', 'start', 'end'],
      'killed during check_site: the old checks end before new ones start (never two at once)')

# HQ offers again a job this agent never started (its claim ran out meanwhile): the old state is put aside, the job
# is claimed afresh, and the rest of the queue is not blocked.
with HQ.lock:
    HQ.jobs[jt]['status'], HQ.jobs[jt]['result'] = 'queued', None
shutil.rmtree(T + '/home/wfo-taken')
agent()
check(result_of(jt).get('result_code') == 'ok' and runs('taken') == 1 and any(f.startswith('%d.json.' % jt) and f.endswith('.old') for f in os.listdir(jobs_dir)),
      'a job offered again before it ever started is claimed afresh (old state kept aside)')

# HQ no longer knows the job when the result comes back (404): set aside as a conflict, not retried forever.
HQ.drop_results = 1
jg = add_job('gone')
agent()
with HQ.lock:
    del HQ.jobs[jg]
agent()
check(state_of(jg)['step'] == 'conflict' and runs('gone') == 1, 'a result HQ answers 404 to: conflict, nothing more is tried')

# A state file that cannot be read stops the agent (it never takes new jobs past a job it cannot see).
open(os.path.join(jobs_dir, '999.json'), 'w').write('{"cut')
jx = add_job('blocked')
check(agent() == 70 and HQ.jobs[jx]['status'] == 'queued', 'an unreadable state file: the agent stops (70) and claims nothing')
os.remove(os.path.join(jobs_dir, '999.json'))
HQ.jobs[jx]['status'] = 'done'

# 7.3 invitations: the site's own WordPress sends the admin a link; nothing is sent twice.
make_site('acme')
ji = add_job('acme', type_='resend_invite')
check(agent() == 0 and result_of(ji).get('result_code') == 'ok' and result_of(ji).get('site_url') == '' and runs('invite-acme') == 1,
      'invite: ok, sent once, no site address in the result')
check(not os.path.exists(os.path.join(jobs_dir, '%d.key' % ji)), 'an invite job has no licence key')
jn = add_job('nosite', type_='resend_invite')
agent()
check(result_of(jn).get('result_code') == 'site_not_found' and runs('invite-nosite') == 0, 'invite for a site that is not on this server: site_not_found')
make_site('nouser')
open(T + '/behaviour/invite-nouser', 'w').write('INVITE=user_not_found\n')
ju = add_job('nouser', type_='resend_invite')
check(agent() == 1 and result_of(ju).get('result_code') == 'user_not_found' and result_of(ju).get('failed_step') == 'invite', 'the site has no such admin: user_not_found')
jv = add_job('acme', type_='resend_invite', payload={'slug': 'acme', 'command': 'rm -rf /'})
agent()
check(result_of(jv).get('result_code') == 'invalid_payload' and runs('invite-acme') == 1, 'an invite payload with extra fields is refused, nothing sent')
make_site('slowmail')
open(T + '/behaviour/invite-slowmail', 'w').write('INVITE_SLEEP=4\n')
jw = add_job('slowmail', type_='resend_invite')
p = agent(wait=False)
for _ in range(100):
    if runs('invite-slowmail') == 1:
        break
    time.sleep(0.1)
p.send_signal(signal.SIGKILL)
p.wait()
time.sleep(4.5)
agent()
check(result_of(jw).get('result_code') == 'ok' and runs('invite-slowmail') == 1,
      'killed while sending: the site\'s own answer (ok) is read afterwards, never sent a second time')
with HQ.lock:
    HQ.jobs[jw]['status'], HQ.jobs[jw]['result'] = 'queued', None
agent()
check(runs('invite-slowmail') == 1 and HQ.jobs[jw]['status'] == 'queued', 'an invitation offered again after it was sent is refused')
HQ.jobs[jw]['status'] = 'done'
make_site('exitlate')
open(T + '/behaviour/invite-exitlate', 'w').write('EXIT=255\n')
je = add_job('exitlate', type_='resend_invite')
agent()
check(result_of(je).get('result_code') == 'ok', 'the email went but WP-CLI failed afterwards: still ok')
make_site('forged')
open(T + '/behaviour/invite-forged', 'w').write('INVITE=mail_failed\nEXTRA="result=ok"\n')
jf2 = add_job('forged', type_='resend_invite')
agent()
check(result_of(jf2).get('result_code') == 'mail_failed', 'a second "result=ok" line without this run\'s word is ignored')
HQ.claim_type = 'create'
jt3 = add_job('acme', type_='resend_invite')
agent()
HQ.claim_type = None
check(state_of(jt3) is None and runs('invite-acme') == 1, 'a claim answer of another type than the job list said: nothing is done')
HQ.jobs[jt3]['status'] = 'done'
HQ.renew_status = 409
jr2 = add_job('acme', type_='resend_invite')
agent()
HQ.renew_status = None
check(runs('invite-acme') == 1 and state_of(jr2) is None, 'HQ takes the invitation back before it goes: nothing sent')
jb2 = add_job('Bad', type_='resend_invite', payload={'slug': '../etc'})
agent()
check(result_of(jb2).get('result_code') == 'invalid_payload', 'an invite payload with a bad slug is refused')
HQ.polled.clear()
cfg = config(max_invites_per_hour='1')
ji2 = add_job('acme', type_='resend_invite')
agent(cfg)
check(HQ.jobs[ji2]['status'] == 'queued' and HQ.polled and 'resend_invite' not in HQ.polled[-1], 'the invitation limit: invitations are not asked for, new sites still are')
HQ.jobs[ji2]['status'] = 'done'

# Local limit.
cfg = config(max_create_per_hour='1')
jm = add_job('limited')
agent(cfg)
check(HQ.jobs[jm]['status'] == 'queued', 'the local hourly limit stops new claims')
agent()
check(HQ.jobs[jm]['status'] == 'done' and runs('limited') == 1, 'without the limit the same job is taken')

server.shutdown()
if failures:
    print(open(T + '/agent.log').read()[-4000:])
else:
    shutil.rmtree(T, ignore_errors=True)
print('%d checks, %d failed' % (checks, failures))
sys.exit(1 if failures else 0)
