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
    def __init__(self, base_url: str):
        parsed = urlsplit(base_url)
        self.host = parsed.hostname
        self.port = parsed.port or 80
        self.cookies = {}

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
                        ck = ck.strip()
                        cv = cv.strip()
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


temp = Path(tempfile.mkdtemp(prefix='tidebites-b2-'))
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


try:
    # 1. Boot isolated MySQL 8.4 instance
    run_cmd([mysqld, '--no-defaults', '--initialize-insecure', '--datadir=' + str(temp / 'mysql')], timeout=60)
    common = [
        mysqld, '--no-defaults', '--datadir=' + str(temp / 'mysql'),
        '--mysqlx=0', '--skip-log-bin', '--performance-schema=OFF', '--innodb-buffer-pool-size=32M',
    ]
    memory = 'TideBitesB2' + suffix
    p = spawn(common + ['--skip-networking', '--shared-memory', '--shared-memory-base-name=' + memory], 'bootstrap')
    bootstrapped = False
    last_boot_err = None
    for _ in range(80):
        try:
            run_cmd(
                [mysql, '--no-defaults', '--protocol=MEMORY', '--shared-memory-base-name=' + memory, '--user=root'],
                "ALTER USER 'root'@'localhost' IDENTIFIED BY '" + credentials['root_password'] + "'; SHUTDOWN;",
                timeout=3,
            )
            bootstrapped = True
            break
        except Exception as exc:
            last_boot_err = exc
            time.sleep(0.15)
    assert bootstrapped, f'MySQL bootstrap failed: {last_boot_err}'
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

    # 2. Run DB regression tests first (gives exact JSON diagnostics), then setup fixture + migration test
    regression = json.loads(run_cmd([php, 'database/manage.php', 'test'], json.dumps(credentials), env, timeout=60))
    print('Database regression: ' + regression['result'] + ' (' + str(len(regression['checks'])) + ' checks)', flush=True)
    assert regression['result'] == 'PASS', regression

    print(fixture('setup'), flush=True)

    mig_payload = dict(credentials, b1_sql=run_cmd(['git', 'show', 'e5a15b7:database/tidebites.sql']))
    print(run_cmd([php, 'tests/b2-check.php'], json.dumps(mig_payload), env), flush=True)

    # 3. Start isolated PHP built-in server with router.php
    port = free_port()
    spawn([php, '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', '-t', '.', 'router.php'], 'php')
    time.sleep(0.5)
    base = f'http://127.0.0.1:{port}'

    # 4. API & Security Tests
    guest_client = HttpClient(base)
    member_a = HttpClient(base)
    member_b = HttpClient(base)
    admin_client = HttpClient(base)

    st, _, _ = guest_client.request('/config/member-auth.php')
    assert st == 404, f'Expected 404 for config/member-auth.php, got {st}'
    print('PASS config/member-auth.php blocked over HTTP', flush=True)

    st, hdrs, sess_a = req_json(member_a, '/api/members/session.php')
    assert st == 200 and sess_a['authenticated'] is False and len(sess_a['csrf_token']) >= 32
    csrf_a = sess_a['csrf_token']
    cookie_a_before = member_a.cookies.get('TIDEBITES_MEMBER')
    assert cookie_a_before, 'TIDEBITES_MEMBER cookie missing'
    assert any('httponly' in c.lower() for c in hdrs.get('set-cookie', [])), 'Session cookie must be HttpOnly'
    print('PASS anonymous session returns CSRF token and HttpOnly TIDEBITES_MEMBER cookie', flush=True)

    st, _, d = req_json(member_a, '/api/members/register.php', 'POST', {
        'name': 'No Csrf', 'email': 'nocsrf@gmail.com', 'phone': '0912345678',
        'password': 'Password123!', 'confirm_password': 'Password123!',
    })
    assert st == 403 and d['code'] == 'CSRF_INVALID'
    print('PASS CSRF protection enforced on register', flush=True)

    st, _, d = req_json(member_a, '/api/members/register.php', 'POST', {
        'name': '', 'email': 'bad-email', 'phone': '123',
        'password': 'short', 'confirm_password': 'other',
    }, csrf=csrf_a)
    assert st == 422 and set(d['fields'].keys()) == {'name', 'email', 'phone', 'password', 'confirm_password'}
    print('PASS register validates name, email, phone, password, confirm_password', flush=True)

    st, _, reg_a = req_json(member_a, '/api/members/register.php', 'POST', {
        'name': 'Alice Ocean', 'email': 'Alice.Ocean@gmail.com', 'phone': '0912-345-678',
        'password': 'AlicePassword99!', 'confirm_password': 'AlicePassword99!',
    }, csrf=csrf_a)
    assert st == 201 and reg_a['authenticated'] is True
    assert reg_a['member']['email'] == 'alice.ocean@gmail.com'
    assert 'password_hash' not in reg_a['member']
    assert member_a.cookies.get('TIDEBITES_MEMBER') != cookie_a_before, 'Session ID must rotate on signup'
    csrf_a = reg_a['csrf_token']
    print('PASS Member A registered, email normalized, session rotated, no password hash leaked', flush=True)

    _, _, sess_b = req_json(member_b, '/api/members/session.php')
    csrf_b = sess_b['csrf_token']
    st, _, dup = req_json(member_b, '/api/members/register.php', 'POST', {
        'name': 'Dup User', 'email': 'ALICE.OCEAN@GMAIL.COM', 'phone': '0912-345-678',
        'password': 'BobPassword99!', 'confirm_password': 'BobPassword99!',
    }, csrf=csrf_b)
    assert st == 409 and dup['code'] == 'EMAIL_TAKEN'
    print('PASS duplicate email rejected with 409 EMAIL_TAKEN', flush=True)

    st, _, reg_b = req_json(member_b, '/api/members/register.php', 'POST', {
        'name': 'Bob Reef', 'email': 'bob.reef@gmail.com', 'phone': '0933-444-555',
        'password': 'BobPassword99!', 'confirm_password': 'BobPassword99!',
    }, csrf=csrf_b)
    assert st == 201 and reg_b['authenticated'] is True
    csrf_b = reg_b['csrf_token']
    print('PASS Member B registered cleanly', flush=True)

    throttle_client = HttpClient(base)
    _, _, st_t = req_json(throttle_client, '/api/members/session.php')
    csrf_t = st_t['csrf_token']
    for attempt in range(5):
        st, _, d = req_json(throttle_client, '/api/members/login.php', 'POST', {
            'email': 'throttle@gmail.com', 'password': 'WrongPassword123!',
        }, csrf=csrf_t)
        assert st == 401 and d['code'] == 'INVALID_CREDENTIALS', f'Attempt {attempt} expected 401 got {st}'
    st, _, d = req_json(throttle_client, '/api/members/login.php', 'POST', {
        'email': 'throttle@gmail.com', 'password': 'WrongPassword123!',
    }, csrf=csrf_t)
    assert st == 429 and d['code'] == 'RATE_LIMITED'
    print('PASS login rate limiting triggers 429 after 5 attempts', flush=True)

    for ep in ['/api/members/profile.php', '/api/members/orders.php', '/api/members/order-detail.php?id=1']:
        st, _, _ = guest_client.request(ep)
        assert st == 401, f'Expected 401 for guest on {ep}, got {st}'
    print('PASS unauthenticated Member Center endpoints return 401', flush=True)

    st, hdrs, _ = member_a.request('/admin/foods/index.php')
    assert st == 303 and 'login.php' in hdrs.get('location', '')
    st, hdrs, _ = member_a.request('/admin/orders/index.php')
    assert st == 303 and 'login.php' in hdrs.get('location', '')
    print('PASS member session cannot access admin pages', flush=True)

    st, _, body = admin_client.request('/admin/login.php')
    assert st == 200
    m_csrf = re.search(r'name="csrf" value="([^"]+)"', body)
    assert m_csrf
    st, hdrs, _ = admin_client.request(
        '/admin/login.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'csrf': m_csrf.group(1), 'username': 'qa_admin', 'password': credentials['admin_password']}).encode(),
    )
    assert st == 303 and 'foods/index.php' in hdrs.get('location', '')
    st, _, _ = admin_client.request('/api/members/profile.php')
    assert st == 401, f'Admin session must not authenticate member API, got {st}'
    print('PASS admin session isolated from member session', flush=True)

    _, _, options = req_json(guest_client, '/api/orders/options.php')
    _, _, menu_items = req_json(guest_client, '/api/foods/list.php')
    meal1 = next(m for m in menu_items if m['id'] == 1)
    meal2 = next(m for m in menu_items if m['id'] == 2)
    tea = next(d for d in options['drink_options'] if d['is_default'])
    milk = next(d for d in options['drink_options'] if not d['is_default'])
    schedule = options['pickup_schedule']

    if schedule['accepting']:
        slot = schedule['date'] + ' ' + schedule['slots'][0]
        st, _, guest_ord = req_json(guest_client, '/api/orders/place.php', 'POST', {
            'member_id': reg_a['member']['id'],
            'customer_name': 'Alice Ocean',
            'phone': '0912-345-678',
            'delivery_location': options['pickup_locations'][0],
            'pickup_time': slot,
            'notes': 'Guest spoof attempt',
            'items': [{'id': meal1['id'], 'quantity': 1, 'expected_price': meal1['price'], 'drink_id': tea['id'], 'expected_drink_upgrade_price': 0}],
            'utensils': [],
        })
        assert st == 200 and guest_ord['order_type'] == 'guest' and guest_ord['discount_amount'] == 0, (st, guest_ord)
        guest_order_id = guest_ord['order_id']
        print('PASS guest order ignores client-spoofed member_id', flush=True)

        st, _, err_csrf = req_json(member_a, '/api/orders/place.php', 'POST', {
            'customer_name': 'Alice Override',
            'phone': '0988-777-666',
            'delivery_location': options['pickup_locations'][1],
            'pickup_time': slot,
            'notes': 'Member A order',
            'items': [{'id': meal1['id'], 'quantity': 1, 'expected_price': meal1['price'], 'drink_id': milk['id'], 'expected_drink_upgrade_price': milk['upgrade_price']}],
            'utensils': [{'code': 'chopsticks', 'quantity': 2, 'expected_price': 5}],
        })
        assert st == 403 and err_csrf['code'] == 'CSRF_INVALID'

        expected_member_total = meal1['price'] + milk['upgrade_price'] + 10
        st, _, ord_a = req_json(member_a, '/api/orders/place.php', 'POST', {
            'customer_name': 'Alice Override',
            'phone': '0988-777-666',
            'delivery_location': options['pickup_locations'][1],
            'pickup_time': slot,
            'notes': 'Member A order',
            'items': [{'id': meal1['id'], 'quantity': 1, 'expected_price': meal1['price'], 'drink_id': milk['id'], 'expected_drink_upgrade_price': milk['upgrade_price']}],
            'utensils': [{'code': 'chopsticks', 'quantity': 2, 'expected_price': 5}],
        }, csrf=csrf_a)
        assert st == 200 and ord_a['order_type'] == 'member' and ord_a['total_amount'] == expected_member_total and ord_a['discount_amount'] == 0, (st, ord_a)
        order_a_id = ord_a['order_id']

        st, _, ord_b = req_json(member_b, '/api/orders/place.php', 'POST', {
            'customer_name': 'Bob Reef',
            'phone': '0933-444-555',
            'delivery_location': options['pickup_locations'][2],
            'pickup_time': slot,
            'notes': 'Member B private order',
            'items': [{'id': meal2['id'], 'quantity': 1, 'expected_price': meal2['price'], 'drink_id': None, 'expected_drink_upgrade_price': 0}],
            'utensils': [],
        }, csrf=csrf_b)
        assert st == 200 and ord_b['order_type'] == 'member', (st, ord_b)
        order_b_id = ord_b['order_id']
        print('PASS member orders linked via server session at standard pricing', flush=True)

        st, _, prof_a = req_json(member_a, '/api/members/profile.php')
        assert st == 200 and prof_a['member']['name'] == 'Alice Ocean' and prof_a['member']['phone'] == '0912-345-678'
        assert prof_a['order_count'] == 1
        assert prof_a['rewards']['enabled'] is False and prof_a['rewards']['points_balance'] is None
        print('PASS checkout contact override does not overwrite member profile; rewards reserved cleanly', flush=True)

        st, _, list_a = req_json(member_a, '/api/members/orders.php')
        assert st == 200 and list_a['total'] == 1 and [o['id'] for o in list_a['orders']] == [order_a_id]

        st, _, det_a = req_json(member_a, f'/api/members/order-detail.php?id={order_a_id}')
        assert st == 200 and det_a['order']['total_amount'] == expected_member_total and det_a['order']['utensils'][0]['quantity'] == 2
        st, _, _ = req_json(member_a, f'/api/members/order-detail.php?id={order_b_id}')
        assert st == 404, f'Member A must get 404 on Member B order, got {st}'
        st, _, _ = req_json(member_a, f'/api/members/order-detail.php?id={guest_order_id}')
        assert st == 404, f'Member A must get 404 on Guest order, got {st}'
        print('PASS PHP backend strictly isolates member order history and detail access', flush=True)

        st, _, admin_list = admin_client.request('/admin/orders/index.php')
        assert st == 200 and 'Member Order' in admin_list and 'Guest Order' in admin_list
        st, _, admin_det_m = admin_client.request(f'/admin/orders/detail.php?id={order_a_id}')
        assert st == 200 and 'Member Order' in admin_det_m and 'password_hash' not in admin_det_m
        st, _, admin_det_g = admin_client.request(f'/admin/orders/detail.php?id={guest_order_id}')
        assert st == 200 and 'Guest Order' in admin_det_g
        print('PASS admin Control Deck distinguishes Member Order vs Guest Order', flush=True)
    else:
        print('SKIP HTTP order placement assertions: ordering window currently closed', flush=True)

    st, _, lo = req_json(member_a, '/api/members/logout.php', 'POST', {}, csrf=csrf_a)
    assert st == 200 and lo['authenticated'] is False
    st, _, _ = member_a.request('/api/members/profile.php')
    assert st == 401
    csrf_a2 = lo['csrf_token']
    cookie_pre_login = member_a.cookies.get('TIDEBITES_MEMBER')
    st, _, li = req_json(member_a, '/api/members/login.php', 'POST', {
        'email': 'alice.ocean@gmail.com', 'password': 'AlicePassword99!',
    }, csrf=csrf_a2)
    assert st == 200 and li['authenticated'] is True
    assert member_a.cookies.get('TIDEBITES_MEMBER') != cookie_pre_login, 'Session ID must rotate on login'
    print('PASS logout destroys session and re-login rotates session ID', flush=True)

    # 5. Browser & 3-size RWD test (375px / 1024px / 1366px)
    browser_env = dict(env, B2_BASE=base, B2_ADMIN_PASSWORD=credentials['admin_password'])
    result = subprocess.run(
        ['node', 'tests/b2-browser.cjs'],
        cwd=ROOT, env=browser_env,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, creationflags=HIDDEN,
    )
    print(result.stdout.decode('utf-8', errors='replace'), flush=True)
    if result.stderr:
        print(result.stderr.decode('utf-8', errors='replace'), flush=True)
    assert result.returncode == 0, 'Browser tests failed'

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
