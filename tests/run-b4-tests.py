import http.client
import json
import os
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
from pathlib import Path
from urllib.parse import urlencode, urlsplit

sys.dont_write_bytecode = True

ROOT = Path(__file__).resolve().parent.parent
HIDDEN = getattr(subprocess, 'CREATE_NO_WINDOW', 0)


def free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


def run_cmd(cmd, stdin_text=None, env=None, timeout=60):
    result = subprocess.run(
        cmd,
        cwd=ROOT,
        env=env,
        input=stdin_text.encode('utf-8') if stdin_text is not None else None,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        timeout=timeout,
        creationflags=HIDDEN,
    )
    out = result.stdout.decode('utf-8', errors='replace')
    err = result.stderr.decode('utf-8', errors='replace')
    if result.returncode != 0:
        raise RuntimeError(f'Command failed ({result.returncode}): {cmd}\nSTDOUT:\n{out}\nSTDERR:\n{err}')
    return out


class HttpClient:
    def __init__(self, base_url: str, cookies=None):
        parsed = urlsplit(base_url)
        self.host = parsed.hostname
        self.port = parsed.port or 80
        self.cookies = dict(cookies or {})

    def request(self, path: str, method: str = 'GET', headers=None, body=None):
        req_headers = dict(headers or {})
        if self.cookies:
            req_headers['Cookie'] = '; '.join(f'{k}={v}' for k, v in self.cookies.items())
        conn = http.client.HTTPConnection(self.host, self.port, timeout=15)
        try:
            conn.request(method, path, body=body, headers=req_headers)
            resp = conn.getresponse()
            raw = resp.read().decode('utf-8', errors='replace')
            resp_headers = {}
            for k, v in resp.getheaders():
                lk = k.lower()
                if lk == 'set-cookie':
                    pair = v.split(';', 1)[0]
                    if '=' in pair:
                        ck, cv = pair.split('=', 1)
                        ck, cv = ck.strip(), cv.strip()
                        if cv == '' or 'max-age=0' in v.lower() or 'expires=thu, 01 jan 1970' in v.lower():
                            self.cookies.pop(ck, None)
                        else:
                            self.cookies[ck] = cv
                    resp_headers.setdefault('set-cookie', []).append(v)
                else:
                    resp_headers[lk] = v
            return resp.status, resp_headers, raw
        finally:
            conn.close()


def req_json(client: HttpClient, path: str, method: str = 'GET', payload=None, csrf=None):
    headers = {}
    body = None
    if payload is not None:
        headers['Content-Type'] = 'application/json'
        body = json.dumps(payload).encode('utf-8')
    if csrf:
        headers['X-CSRF-Token'] = csrf
    status, resp_headers, raw = client.request(path, method=method, headers=headers, body=body)
    data = json.loads(raw) if raw else None
    return status, resp_headers, data


temp = Path(tempfile.mkdtemp(prefix='tidebites-b4-'))
suffix = secrets.token_hex(6)
credentials = {
    'host': '127.0.0.1',
    'port': free_port(),
    'root_password': secrets.token_hex(24),
    'database': 'tbadmin' + suffix,
    'app_user': 'tbadmin_' + suffix,
    'app_password': secrets.token_hex(24),
    'admin_password': secrets.token_hex(24),
    'config': str(temp / 'database.php'),
}
env = dict(
    os.environ,
    TIDEBITES_CONFIG=credentials['config'],
    TIDEBITES_ADMIN_RUNTIME=str(temp / 'admin-runtime'),
    TIDEBITES_MEMBER_RUNTIME=str(temp / 'member-runtime'),
)
mysql = shutil.which('mysql') or r'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe'
mysqld = shutil.which('mysqld') or r'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqld.exe'
php = shutil.which('php')
assert php and Path(mysql).is_file() and Path(mysqld).is_file(), 'Missing php, mysql, or mysqld'

processes = []
handles = []


def spawn(cmd, label):
    h = open(temp / (label + '.log'), 'wb')
    handles.append(h)
    p = subprocess.Popen(cmd, cwd=ROOT, env=env, stdout=h, stderr=h, creationflags=HIDDEN)
    processes.append(p)
    return p


def fixture(action):
    return run_cmd([php, 'tests/admin-fixture.php', action], json.dumps(credentials), env)


def root_sql(sql_text: str):
    return run_cmd(
        [mysql, '--no-defaults', '--host=127.0.0.1', '--port=' + str(credentials['port']),
         '--user=root', '--password=' + credentials['root_password'], credentials['database'], '-N', '-e', sql_text],
        env=env,
    ).strip()


try:
    # 1. Boot isolated MySQL 8.4 instance
    run_cmd([mysqld, '--no-defaults', '--initialize-insecure', '--datadir=' + str(temp / 'mysql')], timeout=60)
    common = [
        mysqld, '--no-defaults', '--datadir=' + str(temp / 'mysql'),
        '--mysqlx=0', '--skip-log-bin', '--performance-schema=OFF', '--innodb-buffer-pool-size=32M',
    ]
    memory = 'TideBitesB4' + suffix
    p = spawn(common + ['--skip-networking', '--shared-memory', '--shared-memory-base-name=' + memory], 'bootstrap')
    bootstrapped = False
    for _ in range(80):
        try:
            run_cmd(
                [mysql, '--no-defaults', '--protocol=MEMORY', '--shared-memory-base-name=' + memory, '--user=root'],
                "ALTER USER 'root'@'localhost' IDENTIFIED BY '" + credentials['root_password'] + "'; SHUTDOWN;",
                timeout=3,
            )
            bootstrapped = True
            break
        except Exception:
            time.sleep(0.15)
    assert bootstrapped, 'MySQL bootstrap failed'
    p.wait(timeout=20)
    spawn(common + ['--bind-address=127.0.0.1', '--port=' + str(credentials['port'])], 'mysql')
    connected = False
    for _ in range(80):
        try:
            with socket.create_connection(('127.0.0.1', credentials['port']), timeout=0.2):
                connected = True
                break
        except OSError:
            time.sleep(0.15)
    assert connected, 'Isolated MySQL did not accept TCP connections'
    print('PASS isolated MySQL started', flush=True)

    # 2. Run database/manage.php test (12 tables, feedback least-privilege) + B-4 migration/unit checks
    db_test = json.loads(run_cmd([php, 'database/manage.php', 'test'], json.dumps({
        'host': '127.0.0.1', 'port': credentials['port'], 'root_password': credentials['root_password'],
    }), env))
    assert db_test['result'] == 'PASS', db_test
    print(f"PASS database/manage.php test ({len(db_test['checks'])} checks)", flush=True)

    b3_sql = run_cmd(['git', 'show', '8c39d2b:database/tidebites.sql'])
    check_out = run_cmd([php, 'tests/b4-check.php'], json.dumps({
        'host': '127.0.0.1', 'port': credentials['port'], 'root_password': credentials['root_password'],
        'b3_sql': b3_sql,
    }), env)
    print(check_out.strip(), flush=True)

    # 3. Provision isolated site DB & start PHP server
    print(fixture('setup'), flush=True)
    web_port = free_port()
    base = f'http://127.0.0.1:{web_port}'
    spawn([php, '-d', 'display_errors=0', '-d', 'log_errors=0', '-S', f'127.0.0.1:{web_port}', 'router.php'], 'php')
    for _ in range(40):
        try:
            st, _, _ = HttpClient(base).request('/index.html')
            if st == 200:
                break
        except Exception:
            time.sleep(0.15)
    else:
        raise RuntimeError('PHP server failed to start')
    print('PASS isolated PHP server started', flush=True)

    guest = HttpClient(base)
    member = HttpClient(base)
    admin = HttpClient(base)

    # Direct access to internal libraries must be blocked (404)
    for blocked in ['/config/recommendations.php', '/config/feedback.php', '/admin/includes/feedback.php']:
        st, _, _ = guest.request(blocked)
        assert st == 404, f'Expected 404 for {blocked}, got {st}'
    print('PASS direct access to B-4 internal config/include files blocked (404)', flush=True)

    # Today's Recommendations API checks
    st, _, _ = guest.request('/api/foods/recommendations.php', method='POST')
    assert st == 405, f'Expected 405 for POST recommendations, got {st}'
    st, _, rec1 = req_json(guest, '/api/foods/recommendations.php')
    st2, _, rec2 = req_json(guest, '/api/foods/recommendations.php')
    assert st == 200 and st2 == 200 and rec1['count'] == 3 and rec1 == rec2, (rec1, rec2)
    assert rec1['timezone'] == 'Asia/Taipei'
    assert all(it['category'] in ('meals', 'desserts') for it in rec1['items'])
    print('PASS Today\'s Recommendations API returns deterministic 3 active meals/desserts (Asia/Taipei)', flush=True)

    # Register member for feedback tests
    st, _, s_mem = req_json(member, '/api/members/session.php')
    assert st == 200
    st, _, reg = req_json(member, '/api/members/register.php', 'POST', {
        'name': 'Marina Wave',
        'email': 'marina.wave@gmail.com',
        'phone': '0912-345-678',
        'password': 'MarinaPassword123!',
        'confirm_password': 'MarinaPassword123!',
    }, csrf=s_mem['csrf_token'])
    assert st == 201, reg
    csrf_mem = reg['csrf_token']
    member_id = reg['member']['id']

    # Feedback validation errors (422)
    st, _, err_cat = req_json(guest, '/api/feedback/submit.php', 'POST', {'category': 'BadCat', 'message': 'Hi'})
    assert st == 422 and 'category' in err_cat['fields'], (st, err_cat)
    st, _, err_email = req_json(guest, '/api/feedback/submit.php', 'POST', {'email': 'bad-email', 'category': 'Others', 'message': 'Hi'})
    assert st == 422 and 'email' in err_email['fields'], (st, err_email)
    st, _, err_len = req_json(guest, '/api/feedback/submit.php', 'POST', {'category': 'Others', 'message': 'a' * 1001})
    assert st == 422 and 'message' in err_len['fields'], (st, err_len)
    print('PASS Feedback API validates category, optional email, and 1000-char message limit (422)', flush=True)

    # Guest submission (also attempts to spoof member_id -> must be ignored) + XSS payload to verify admin escaping
    tok_guest = 'fb_guest_tok_' + secrets.token_hex(8)
    guest_payload = {
        'member_id': member_id,
        'name': '',
        'email': '',
        'category': 'Food Quality',
        'message': 'Loved the pasta! <script>window.__xss=1</script>',
        'request_token': tok_guest,
    }
    st, _, fb1 = req_json(guest, '/api/feedback/submit.php', 'POST', guest_payload)
    assert st == 201 and fb1['is_member'] is False and fb1['idempotent_replay'] is False, (st, fb1)
    stored_mid = root_sql(f"SELECT COALESCE(member_id, 0) FROM feedback WHERE id={fb1['feedback_id']}")
    assert stored_mid == '0', f'Spoofed member_id was stored: {stored_mid}'

    # Idempotent replay with same request_token -> 200 replay, no duplicate row
    st, _, fb1_replay = req_json(guest, '/api/feedback/submit.php', 'POST', guest_payload)
    assert st == 200 and fb1_replay['feedback_id'] == fb1['feedback_id'] and fb1_replay['idempotent_replay'] is True, (st, fb1_replay)

    # Conflicting payload with same request_token -> 409 IDEMPOTENCY_CONFLICT
    st, _, fb_conf = req_json(guest, '/api/feedback/submit.php', 'POST', dict(guest_payload, message='Different message'))
    assert st == 409 and fb_conf['code'] == 'IDEMPOTENCY_CONFLICT', (st, fb_conf)

    # Duplicate content without same token within 60s -> 409 DUPLICATE_FEEDBACK
    st, _, fb_dup = req_json(guest, '/api/feedback/submit.php', 'POST', {
        'category': 'Food Quality',
        'message': 'Loved the pasta! <script>window.__xss=1</script>',
    })
    assert st == 409 and fb_dup['code'] == 'DUPLICATE_FEEDBACK', (st, fb_dup)
    print('PASS Guest feedback ignores spoofed member_id, replays idempotent token, and blocks duplicate submissions', flush=True)

    # Member submission requires CSRF & links member_id server-side
    st, _, fb_nocsrf = req_json(member, '/api/feedback/submit.php', 'POST', {
        'name': 'Marina Wave',
        'email': 'marina.wave@gmail.com',
        'category': 'Suggestions',
        'message': 'More seafood specials please!',
    })
    assert st == 403 and fb_nocsrf['code'] == 'CSRF_INVALID', (st, fb_nocsrf)

    st, _, fb2 = req_json(member, '/api/feedback/submit.php', 'POST', {
        'name': 'Marina Wave',
        'email': 'marina.wave@gmail.com',
        'category': 'Suggestions',
        'message': 'More seafood specials please!',
    }, csrf=csrf_mem)
    assert st == 201 and fb2['is_member'] is True, (st, fb2)
    stored_mid2 = root_sql(f"SELECT member_id FROM feedback WHERE id={fb2['feedback_id']}")
    assert int(stored_mid2) == member_id, f'Expected member_id {member_id}, got {stored_mid2}'
    print('PASS Member feedback enforces CSRF and links authenticated member_id on server', flush=True)

    # Rate limiting test: we already did 2 inserts (fb1, fb2); 3 more succeed (total 5), 6th returns 429 RATE_LIMITED
    for i in range(3):
        st, _, _ = req_json(guest, '/api/feedback/submit.php', 'POST', {
            'category': 'Delivery Service',
            'message': f'Rate limit probe #{i + 1}',
        })
        assert st == 201, f'Expected 201 for probe {i + 1}, got {st}'
    st, _, rl = req_json(guest, '/api/feedback/submit.php', 'POST', {
        'category': 'Delivery Service',
        'message': 'Rate limit probe #6 should be blocked',
    })
    assert st == 429 and rl['code'] == 'RATE_LIMITED', (st, rl)
    print('PASS Feedback API rate limiting enforces 429 RATE_LIMITED after 5 submissions', flush=True)

    # Clear rate-limits file so browser QA can submit 1 member feedback cleanly!
    rl_file = temp / 'member-runtime' / 'rate-limits.json'
    if rl_file.exists():
        rl_file.unlink()

    # Admin Feedback Management auth, isolation, escaping, filter, CSRF, and mark read/unread
    st, hdrs, _ = guest.request('/admin/feedback/index.php')
    assert st == 303 and 'admin/login.php' in hdrs.get('location', ''), (st, hdrs)
    st, hdrs, _ = member.request('/admin/feedback/index.php')
    assert st == 303 and 'admin/login.php' in hdrs.get('location', ''), 'Member must not access Admin Feedback'

    st, _, login_html = admin.request('/admin/login.php')
    csrf_login = re.search(r'name="csrf" value="([^"]+)"', login_html).group(1)
    st, hdrs, _ = admin.request(
        '/admin/login.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'csrf': csrf_login, 'username': 'qa_admin', 'password': credentials['admin_password']}).encode(),
    )
    assert st == 303 and 'admin/foods/index.php' in hdrs.get('location', '')

    st, _, fb_html = admin.request('/admin/feedback/index.php')
    assert st == 200
    assert '&lt;script&gt;window.__xss=1&lt;/script&gt;' in fb_html, 'XSS payload not HTML-escaped in Admin Feedback!'
    assert '<script>window.__xss=1</script>' not in fb_html, 'Raw script tag rendered in Admin Feedback!'
    assert 'More seafood specials please!' in fb_html

    # Category filter
    st, _, cat_html = admin.request('/admin/feedback/index.php?category=Suggestions')
    assert st == 200 and 'More seafood specials please!' in cat_html and 'Rate limit probe #1' not in cat_html

    # Status POST without CSRF -> 403
    st, _, _ = admin.request(
        '/admin/feedback/status.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'id': str(fb1['feedback_id']), 'is_read': '1'}).encode(),
    )
    assert st == 403, f'Expected 403 without CSRF, got {st}'

    # Mark fb1 as read -> verify DB -> mark unread -> verify DB
    csrf_admin = re.search(r'name="csrf" value="([^"]+)"', fb_html).group(1)
    st, hdrs, _ = admin.request(
        '/admin/feedback/status.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'csrf': csrf_admin, 'id': str(fb1['feedback_id']), 'is_read': '1', 'return_category': 'Food Quality'}).encode(),
    )
    assert st == 303 and 'category=Food+Quality' in hdrs.get('location', ''), (st, hdrs)
    assert root_sql(f"SELECT is_read FROM feedback WHERE id={fb1['feedback_id']}") == '1'

    st, hdrs, _ = admin.request(
        '/admin/feedback/status.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'csrf': csrf_admin, 'id': str(fb1['feedback_id']), 'is_read': '0'}).encode(),
    )
    assert st == 303
    assert root_sql(f"SELECT is_read FROM feedback WHERE id={fb1['feedback_id']}") == '0'
    print('PASS Admin Feedback Management enforces auth/member-isolation/CSRF, escapes XSS, filters, and toggles read/unread', flush=True)

    # 4. Run 3-size Browser + RWD + Visual Screenshot Test
    browser_env = dict(
        env,
        B4_BASE=base,
        B4_ADMIN_PASSWORD=credentials['admin_password'],
        B4_MEMBER_EMAIL='marina.wave@gmail.com',
        B4_MEMBER_PASSWORD='MarinaPassword123!',
    )
    result = subprocess.run(
        ['node', 'tests/b4-browser.cjs'],
        cwd=ROOT, env=browser_env,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, creationflags=HIDDEN,
    )
    print(result.stdout.decode('utf-8', errors='replace'), flush=True)
    if result.stderr:
        print(result.stderr.decode('utf-8', errors='replace'), flush=True)
    assert result.returncode == 0, 'B-4 browser tests failed'

finally:
    try:
        print(fixture('shutdown'), flush=True)
    except Exception:
        pass
    for p in processes:
        if p.poll() is None:
            p.terminate()
    for p in processes:
        try:
            p.wait(timeout=15)
        except Exception:
            p.kill()
    for h in handles:
        h.close()
    (temp / 'database.php').unlink(missing_ok=True)
    print('Isolated logs: ' + str(temp), flush=True)
