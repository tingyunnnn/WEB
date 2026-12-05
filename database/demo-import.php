<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function tb_import_demo_data(array $input): array
{
    $target = [
        'host' => $input['host'] ?? '127.0.0.1',
        'port' => $input['port'] ?? 3306,
        'database' => tb_database_name((string)($input['database'] ?? 'tidebites')),
    ];
    $config = tidebites_db_config();
    if (!in_array($target['host'], ['127.0.0.1', 'localhost', '::1'], true)
        || ($config['host'] ?? null) !== $target['host'] || ($config['port'] ?? null) !== $target['port']
        || ($config['database'] ?? null) !== $target['database']) {
        throw new RuntimeException('Demo import requires a local database and a target matching the website configuration. Check -DbHost, -Port, and -Database.');
    }

    $pdo = tidebites_connect($config);
    $connection = $pdo->query('SELECT DATABASE() AS db, @@port AS port, VERSION() AS version')->fetch();
    if ($connection['db'] !== $target['database'] || (int)$connection['port'] !== $target['port']
        || str_contains(strtolower($connection['version']), 'mariadb')
        || version_compare($connection['version'], '8.4', '<')) {
        throw new RuntimeException('Demo import requires the configured TideBites database on MySQL 8.4 or newer.');
    }

    $lines = file(__DIR__ . '/demo-data.sql', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) throw new RuntimeException('Cannot read demo-data.sql.');
    $statements = array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== '' && !str_starts_with($line, '--')));
    if (!$statements) throw new RuntimeException('demo-data.sql is empty.');

    $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
    $pdo->beginTransaction();
    try {
        $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
        $needed = ['food_items', 'drink_options', 'utensils', 'admins', 'members', 'orders', 'order_items',
            'order_utensils', 'member_points_accounts', 'member_points_ledger', 'feedback'];
        if (array_diff($needed, $tables)) {
            throw new RuntimeException('Required TideBites tables are missing or are not transactional. Run the documented install or migration first.');
        }

        $status = tb_demo_data_status($pdo);
        if ($status === 'not_imported') {
            tb_demo_check_seed_menu($pdo);
            $setup = $pdo->prepare(array_shift($statements));
            $setup->execute([
                password_hash('TideBitesDemoAdmin26!', PASSWORD_BCRYPT),
                password_hash('TideBitesDemoMember26!', PASSWORD_BCRYPT),
            ]);
            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }
            $status = 'imported';
        }
        $pdo->commit();
        return ['result' => 'PASS', 'target' => $target, 'demo_data' => $status];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && in_array($error->getCode(), ['42S02', '42S22'], true)) {
            throw new RuntimeException('Required TideBites schema is missing. Run the documented install or migration first.');
        }
        throw $error;
    }
}

function tb_demo_data_status(PDO $pdo): string
{
    $admins = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE username = 'demo_admin'")->fetchColumn();
    $members = (int)$pdo->query("SELECT COUNT(*) FROM members
        WHERE email IN ('mia.demo@tidebites.example', 'liam.demo@tidebites.example')")->fetchColumn();
    $orders = $pdo->query("SELECT request_token, request_hash FROM orders
        WHERE request_token LIKE 'tb-demo-order-%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $feedback = $pdo->query("SELECT request_token, request_hash FROM feedback
        WHERE request_token LIKE 'tb-demo-feedback-%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!$admins && !$members && !$orders && !$feedback) return 'not_imported';

    $expected = [];
    foreach (['order' => 13, 'feedback' => 3] as $kind => $count) {
        for ($i = 1; $i <= $count; ++$i) {
            $token = sprintf('tb-demo-%s-%02d', $kind, $i);
            $expected[$token] = hash('sha256', 'tidebites-demo-v1:' . $token);
        }
    }
    if ($admins === 1 && $members === 2 && ($orders + $feedback) == $expected) return 'already_imported';

    throw new RuntimeException('Demo identifiers are already in use or a prior import is incomplete. Nothing was changed. Keep this database and use a fresh local TideBites database for the demo.');
}

function tb_demo_check_seed_menu(PDO $pdo): void
{
    $expected = require __DIR__ . '/seed-fixture.php';
    $items = $pdo->query('SELECT id, name, category, price, is_active, promo_tag FROM food_items
        WHERE id BETWEEN 1 AND 22')->fetchAll(PDO::FETCH_UNIQUE);
    $tags = [4 => 'Finals Special', 16 => 'Limited Edition', 18 => 'Seasonal Pick'];
    foreach ($expected as $seed) {
        $id = $seed['id'];
        $item = $items[$id] ?? null;
        if (!$item || $item['name'] !== $seed['name'] || $item['category'] !== $seed['category']
            || (string)$item['price'] !== $seed['price'] || (int)$item['is_active'] !== 1
            || (isset($tags[$id]) && $item['promo_tag'] !== null && $item['promo_tag'] !== $tags[$id])) {
            throw new RuntimeException('The seed menu differs or a campaign tag conflicts. Nothing was changed. Keep this menu and use a fresh local TideBites database for the demo.');
        }
    }

    $drinks = $pdo->query('SELECT food_item_id, upgrade_price FROM drink_options
        WHERE is_active = 1 AND food_item_id IN (21, 22)')->fetchAll(PDO::FETCH_KEY_PAIR);
    $utensils = $pdo->query("SELECT code, price FROM utensils WHERE is_active = 1 AND max_quantity >= 2
        AND code IN ('chopsticks', 'spoon', 'straw')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($drinks != [21 => '0.00', 22 => '20.00'] || $utensils != ['chopsticks' => '5.00', 'spoon' => '5.00', 'straw' => '5.00']) {
        throw new RuntimeException('Seed drink or utensil options differ. Nothing was changed. Use a fresh local TideBites database for the demo.');
    }
}
