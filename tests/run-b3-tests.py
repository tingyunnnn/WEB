import concurrent.futures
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

    def clone(self):
        return HttpClient(f'http://{self.host}:{self.port}', self.cookies)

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


temp = Path(tempfile.mkdtemp(prefix='tidebites-b3-'))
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
    memory = 'TideBitesB3' + suffix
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

    # 2. DB regression (68 checks) + B-2 -> B-3 migration & pure math checks
    regression = json.loads(run_cmd([php, 'database/manage.php', 'test'], json.dumps(credentials), env, timeout=60))
    print('Database regression: ' + regression['result'] + ' (' + str(len(regression['checks'])) + ' checks)', flush=True)
    assert regression['result'] == 'PASS', regression

    print(fixture('setup'), flush=True)
    mig_payload = dict(credentials, b2_sql=run_cmd(['git', 'show', 'd973cd9:database/tidebites.sql']))
    print(run_cmd([php, 'tests/b3-check.php'], json.dumps(mig_payload), env), flush=True)

    # Insert one historical legacy student-discount order (explicit UTC timestamp) so admin distinction is exercised too.
    root_sql(
        "INSERT INTO orders (member_id, customer_name, phone, delivery_location, subtotal, discount_amount, total_amount, discount_type, pricing_version, created_at) "
        "VALUES (NULL, 'Historical Student', '0911-222-333', 'Campus Main Gate', 129.00, 13.00, 116.00, 'legacy', 1, '2026-11-20 04:00:00');"
    )

    # 3. Start isolated PHP server
    port = free_port()
    spawn([php, '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', '-t', '.', 'router.php'], 'php')
    time.sleep(0.5)
    base = f'http://127.0.0.1:{port}'

    guest = HttpClient(base)
    member_a = HttpClient(base)
    member_b = HttpClient(base)
    admin = HttpClient(base)

    # Register Member A & Member B
    _, _, s_a = req_json(member_a, '/api/members/session.php')
    st, _, reg_a = req_json(member_a, '/api/members/register.php', 'POST', {
        'name': 'Marina Wave', 'email': 'marina.wave@gmail.com', 'phone': '0912-345-678',
        'password': 'MarinaPassword123!', 'confirm_password': 'MarinaPassword123!',
    }, csrf=s_a['csrf_token'])
    assert st == 201 and reg_a['member']['points_balance'] == 0
    csrf_a = reg_a['csrf_token']
    member_a_id = reg_a['member']['id']

    _, _, s_b = req_json(member_b, '/api/members/session.php')
    st, _, reg_b = req_json(member_b, '/api/members/register.php', 'POST', {
        'name': 'Finn Reef', 'email': 'finn.reef@gmail.com', 'phone': '0933-444-555',
        'password': 'FinnPassword123!', 'confirm_password': 'FinnPassword123!',
    }, csrf=s_b['csrf_token'])
    assert st == 201
    print('PASS registered Member A and Member B with 0 initial points', flush=True)

    # Admin login + add limited-time promo tag "Midterm Special" to food #1
    st, _, login_html = admin.request('/admin/login.php')
    m_csrf = re.search(r'name="csrf" value="([^"]+)"', login_html)
    assert st == 200 and m_csrf
    st, hdrs, _ = admin.request(
        '/admin/login.php', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({'csrf': m_csrf.group(1), 'username': 'qa_admin', 'password': credentials['admin_password']}).encode(),
    )
    assert st == 303 and 'foods/index.php' in hdrs.get('location', '')

    st, _, edit_html = admin.request('/admin/foods/edit.php?id=1')
    e_csrf = re.search(r'name="csrf" value="([^"]+)"', edit_html)
    assert st == 200 and e_csrf
    st, hdrs, _ = admin.request(
        '/admin/foods/edit.php?id=1', method='POST',
        headers={'Content-Type': 'application/x-www-form-urlencoded'},
        body=urlencode({
            'csrf': e_csrf.group(1),
            'name': 'Thai Basil Pork Rice',
            'description': 'Savory minced pork with fragrant basil and vegetables, served over fluffy rice and topped with two sunny-side-up eggs. A hearty pick for a busy day.',
            'price': '129',
            'category': 'meals',
            'promo_tag': 'Midterm Special',
            'image_alt': 'Thai basil minced pork and vegetables served with rice and two fried eggs.',
            'sort_order': '1',
            'is_active': '1',
        }).encode(),
    )
    assert st == 303, f'Admin edit promo_tag expected 303 got {st}'
    _, _, menu_items = req_json(guest, '/api/foods/list.php')
    meal1 = next(m for m in menu_items if m['id'] == 1)
    assert meal1['promo_tag'] == 'Midterm Special', meal1
    print('PASS admin adds limited-time promo_tag and menu API returns it', flush=True)

    # Quote & Place tests
    _, _, options = req_json(guest, '/api/orders/options.php')
    assert options['pricing_version'] == 3 and options['rewards_rules']['discount_percent'] == 10
    milk = next(d for d in options['drink_options'] if not d['is_default'])
    tea = next(d for d in options['drink_options'] if d['is_default'])
    schedule = options['pickup_schedule']

    # Guest quote vs Member quote
    quote_items = [{'id': meal1['id'], 'quantity': 1, 'expected_price': meal1['price'], 'drink_id': milk['id'], 'expected_drink_upgrade_price': milk['upgrade_price']}]
    quote_tools = [{'code': 'chopsticks', 'quantity': 2, 'expected_price': 5}]
    st, _, gq = req_json(guest, '/api/orders/quote.php', 'POST', {'items': quote_items, 'utensils': quote_tools, 'redeem_points': False})
    assert st == 200 and gq['quote']['total_amount'] == 159 and gq['quote']['member_discount_amount'] == 0 and gq['quote']['points_earned'] == 0
    st, _, gq_err = req_json(guest, '/api/orders/quote.php', 'POST', {'items': quote_items, 'utensils': quote_tools, 'redeem_points': True})
    assert st == 422 and gq_err['code'] == 'MEMBER_ONLY_REWARD'

    st, _, mq = req_json(member_a, '/api/orders/quote.php', 'POST', {'items': quote_items, 'utensils': quote_tools, 'redeem_points': False})
    assert st == 200 and mq['quote']['member_discount_amount'] == 15 and mq['quote']['total_amount'] == 144 and mq['quote']['points_earned'] == 1
    print('PASS server quote endpoint computes guest vs member pricing accurately', flush=True)

    if schedule['accepting']:
        slot = schedule['date'] + ' ' + schedule['slots'][0]

        # Member A order with idempotency token -> earns +1 pt (balance 0 -> 1)
        tok1 = 'tb_idemp_' + secrets.token_hex(12)
        payload1 = {
            'customer_name': 'Marina Wave',
            'phone': '0912-345-678',
            'delivery_location': options['pickup_locations'][0],
            'pickup_time': slot,
            'notes': 'First B-3 member order',
            'items': quote_items,
            'utensils': quote_tools,
            'redeem_points': False,
            'request_token': tok1,
        }
        st, _, ord1 = req_json(member_a, '/api/orders/place.php', 'POST', payload1, csrf=csrf_a)
        assert st == 200 and ord1['total_amount'] == 144 and ord1['member_discount_amount'] == 15 and ord1['points_earned'] == 1 and ord1['points_balance_after'] == 1 and ord1['idempotent_replay'] is False, ord1

        # Replay exact same request_token & payload -> returns same order, NO double earn!
        st, _, ord1_replay = req_json(member_a, '/api/orders/place.php', 'POST', payload1, csrf=csrf_a)
        assert st == 200 and ord1_replay['order_id'] == ord1['order_id'] and ord1_replay['idempotent_replay'] is True and ord1_replay['points_balance_after'] == 1, ord1_replay

        # Same request_token with different payload -> 409 IDEMPOTENCY_CONFLICT!
        bad_payload = dict(payload1, notes='Tampered replay')
        st, _, conflict = req_json(member_a, '/api/orders/place.php', 'POST', bad_payload, csrf=csrf_a)
        assert st == 409 and conflict['code'] == 'IDEMPOTENCY_CONFLICT', (st, conflict)
        print('PASS backend idempotency replays existing order without double points and rejects payload conflict', flush=True)

        # Transaction rollback test: force ledger insert failure -> zero order created & points balance unchanged!
        root_sql("CREATE TRIGGER qa_fail_ledger BEFORE INSERT ON member_points_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated ledger failure';")
        try:
            orders_before = int(root_sql('SELECT COUNT(*) FROM orders'))
            bal_before = int(root_sql(f'SELECT balance FROM member_points_accounts WHERE member_id={member_a_id}'))
            st, _, _ = req_json(member_a, '/api/orders/place.php', 'POST', dict(payload1, request_token='tb_fail_' + secrets.token_hex(10)), csrf=csrf_a)
            assert st == 503, f'Expected 503 on forced ledger failure, got {st}'
            assert int(root_sql('SELECT COUNT(*) FROM orders')) == orders_before
            assert int(root_sql(f'SELECT balance FROM member_points_accounts WHERE member_id={member_a_id}')) == bal_before
            print('PASS transaction rollback leaves orders and points unchanged on failure', flush=True)
        finally:
            root_sql('DROP TRIGGER IF EXISTS qa_fail_ledger;')

        # Concurrency redemption race test: set Member A to exactly 10 pts, send 2 parallel redeem requests!
        root_sql(f'UPDATE member_points_accounts SET balance=10 WHERE member_id={member_a_id};')

        def fire_redeem(idx):
            c = member_a.clone()
            p_race = dict(payload1, redeem_points=True, request_token=f'tb_race_{idx}_' + secrets.token_hex(10))
            return req_json(c, '/api/orders/place.php', 'POST', p_race, csrf=csrf_a)

        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            f1 = pool.submit(fire_redeem, 1)
            f2 = pool.submit(fire_redeem, 2)
            r1, r2 = f1.result(), f2.result()

        statuses = sorted([r1[0], r2[0]])
        assert statuses == [200, 422], f'Expected [200, 422] for concurrent 10-pt redemption race, got {statuses} ({r1}, {r2})'
        winner = r1[2] if r1[0] == 200 else r2[2]
        loser = r2[2] if r1[0] == 200 else r1[2]
        assert winner['points_spent'] == 10 and winner['points_discount_amount'] == 30 and winner['points_earned'] == 1 and winner['total_amount'] == 114
        assert loser['code'] == 'INSUFFICIENT_POINTS'
        final_bal = int(root_sql(f'SELECT balance FROM member_points_accounts WHERE member_id={member_a_id}'))
        assert final_bal == 1, f'Expected balance 1 (10 - 10 + 1), got {final_bal}'
        print('PASS concurrent redemption race strictly serialized: 1 succeeds, 1 rejected INSUFFICIENT_POINTS, non-negative balance', flush=True)

        # Member points privacy: Guest gets 401; Member B sees only 0 pts & empty history.
        st, _, _ = guest.request('/api/members/points.php')
        assert st == 401
        st, _, pts_b = req_json(member_b, '/api/members/points.php')
        assert st == 200 and pts_b['rewards']['points_balance'] == 0 and pts_b['total'] == 0
        st, _, pts_a = req_json(member_a, '/api/members/points.php')
        assert st == 200 and pts_a['rewards']['points_balance'] == 1 and pts_a['total'] >= 3
        print('PASS Member Center points API strictly isolated per authenticated member', flush=True)

        # Prepare Member A with 12 pts so browser test can test live opt-in redemption (12 -> 12 - 10 + 1 = 3 pts)
        root_sql(f'UPDATE member_points_accounts SET balance=12 WHERE member_id={member_a_id};')
    else:
        print('SKIP HTTP order placement assertions: ordering window closed', flush=True)

    # 4. Run 3-size Browser + RWD + Visual Screenshot Test
    browser_env = dict(
        env,
        B3_BASE=base,
        B3_ADMIN_PASSWORD=credentials['admin_password'],
        B3_MEMBER_EMAIL='marina.wave@gmail.com',
        B3_MEMBER_PASSWORD='MarinaPassword123!',
    )
    result = subprocess.run(
        ['node', 'tests/b3-browser.cjs'],
        cwd=ROOT, env=browser_env,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120, creationflags=HIDDEN,
    )
    print(result.stdout.decode('utf-8', errors='replace'), flush=True)
    if result.stderr:
        print(result.stderr.decode('utf-8', errors='replace'), flush=True)
    assert result.returncode == 0, 'B-3 browser tests failed'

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
