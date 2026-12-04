<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
function tb_b1_migrate(PDO $pdo, string $database): array {
    $pdo->exec('USE `' . tb_database_name($database) . '`');
    $q=$pdo->prepare("SELECT CHECK_CLAUSE FROM information_schema.check_constraints WHERE constraint_schema=? AND constraint_name='chk_food_category'");
    $q->execute([$database]); $clause=$q->fetchColumn();
    if (!$clause || !str_contains($clause, 'drinks')) {
        $pdo->exec("ALTER TABLE food_items " . ($clause ? "DROP CHECK chk_food_category, " : "") . "ADD CONSTRAINT chk_food_category CHECK(category COLLATE utf8mb4_0900_as_cs IN ('meals','desserts','drinks'))");
    }
    $columns=[
      'orders'=>['drink_upgrade_amount'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','utensil_amount'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','discount_type'=>"VARCHAR(32) NOT NULL DEFAULT 'legacy'",'pricing_version'=>'SMALLINT NOT NULL DEFAULT 1'],
      'order_items'=>['drink_food_item_id'=>'INT UNSIGNED NULL','drink_name'=>'VARCHAR(150) NULL','drink_upgrade_unit_price'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','drink_choice'=>"VARCHAR(20) NULL"]
    ];
    $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=? AND table_name=? AND column_name=?');
    foreach($columns as $table=>$fields) foreach($fields as $column=>$definition) {
      $q->execute([$database,$table,$column]);
      if (!$q->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD $column $definition");
    }
    $q=$pdo->prepare("SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=? AND constraint_name='fk_order_drink'");
    $q->execute([$database]);
    if (!$q->fetchColumn()) $pdo->exec('ALTER TABLE order_items ADD CONSTRAINT fk_order_drink FOREIGN KEY(drink_food_item_id) REFERENCES food_items(id) ON DELETE SET NULL');
    foreach(preg_split('/^-- statement\s*$/m',file_get_contents(__DIR__.'/b1.sql')) as $sql) if(trim($sql)) $pdo->exec($sql);
    foreach(preg_split('/^-- statement\s*$/m',file_get_contents(__DIR__.'/b1-seed.sql')) as $sql) if(trim($sql)) $pdo->exec($sql);
    return ['b1'=>'READY'];
}
