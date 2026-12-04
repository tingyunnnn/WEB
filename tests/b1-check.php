<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/database/tools.php';
require dirname(__DIR__).'/config/ordering.php';
$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if(($input['port']??3306)===3306 || !preg_match('/\Atbadmin[0-9a-f]+\z/',$input['database']??'')) throw new RuntimeException('Isolated database required.');
$pdo=tb_admin_connection($input); $db=$input['database']; $pdo->exec("USE `$db`");
function ok(bool $value,string $name): void { if(!$value) throw new RuntimeException($name); echo "PASS $name\n"; }
function quote(array $data): array {global $pdo; $pdo->beginTransaction();try{return tb_quote($pdo,$data);}finally{$pdo->rollBack();}}
function reject(array $data,string $name): void {try {quote($data);}catch(TbOrderError $e){ok(true,$name);return;}throw new RuntimeException($name);}
if(isset($input['legacy_sql'])) {
    $legacy=$db.'legacy';
    foreach(preg_split('/^-- statement\s*$/m',str_replace('`tidebites`','`'.$legacy.'`',$input['legacy_sql'])) as $sql) if(trim($sql)) $pdo->exec($sql);
    $pdo->exec("INSERT INTO admins(username,password_hash) VALUES ('preserve','".password_hash('test-only-historical-password',PASSWORD_DEFAULT)."')");
    $pdo->exec("INSERT INTO orders(delivery_location,subtotal,discount_amount,total_amount) VALUES ('Old pickup',150,15,135)");
    $old=$pdo->query('SELECT * FROM orders')->fetchAll();$admins=$pdo->query('SELECT * FROM admins')->fetchAll();
    tb_migrate($pdo,$legacy);tb_migrate($pdo,$legacy);
    ok($old[0]['total_amount']===$pdo->query('SELECT total_amount FROM orders')->fetchColumn(),'legacy migration total unchanged');
    ok($admins===$pdo->query('SELECT * FROM admins')->fetchAll(),'legacy migration admins unchanged');
    ok((int)$pdo->query('SELECT COUNT(*) FROM food_items')->fetchColumn()===22,'legacy migration seeds once');
    $pdo->exec("USE `$db`");
}
$before=$pdo->query('SELECT * FROM food_items ORDER BY id')->fetchAll(); tb_migrate($pdo,$db);tb_migrate($pdo,$db);
ok($before===$pdo->query('SELECT * FROM food_items ORDER BY id')->fetchAll(),'migration repeat preserves menu');
ok(count($before)===22,'22 initial foods');
$o=tb_order_options($pdo);ok(count($o['drink_options'])===2&&count($o['utensils'])===3,'options');
$t=$o['drink_options'][0]['id'];$m=$o['drink_options'][1]['id'];
$pdo->exec('UPDATE food_items SET price=150 WHERE id=1');
$meal=['id'=>1,'quantity'=>1,'expected_price'=>150,'drink_id'=>$t,'expected_drink_upgrade_price'=>0];
$tool=['code'=>'chopsticks','quantity'=>1,'expected_price'=>5];
$data=['items'=>[$meal],'utensils'=>[$tool]];
ok(quote($data)['total_amount']===155,'example A 155');
$milk=$meal;$milk['drink_id']=$m;$milk['expected_drink_upgrade_price']=20;$milk['quantity']=2;
$tea=['id'=>$t,'quantity'=>1,'expected_price'=>25,'drink_id'=>null,'expected_drink_upgrade_price'=>0];
$example=['items'=>[$milk,$tea],'utensils'=>[['code'=>'chopsticks','quantity'=>2,'expected_price'=>5],['code'=>'spoon','quantity'=>1,'expected_price'=>5]]];
ok(quote($example)['total_amount']===380,'example B 380');
$none=$meal;$none['drink_id']=null;
ok(quote(['items'=>[$none]])['total_amount']===150,'example C 150');
ok(count(quote(['items'=>[$meal,$milk,$none,$tea]])['items'])===4,'same food distinct drinks and standalone');
foreach([-1,1.5,true,11,'1'] as $qty){$bad=$data;$bad['utensils'][0]['quantity']=$qty;reject($bad,'reject utensil quantity '.json_encode($qty));}
$all=array_map(fn($u)=>['code'=>$u['code'],'quantity'=>10,'expected_price'=>5],$o['utensils']);ok(quote(['items'=>[$none],'utensils'=>$all])['total_amount']===300,'10 each separately');
foreach([true,false,'yes',null] as $flag) reject($data+['student_discount'=>$flag],'reject legacy discount '.json_encode($flag));
reject(['items'=>[$meal,$meal]],'reject duplicate line');
$bad=$data;$bad['items'][0]['quantity']=true;reject($bad,'reject bool item quantity');
$bad=$data;$bad['items'][0]['expected_price']=1;reject($bad,'food price change');
$bad=$example;$bad['items'][0]['expected_drink_upgrade_price']=0;reject($bad,'upgrade price change');
$bad=$data;$bad['utensils'][0]['expected_price']=0;reject($bad,'utensil price change');
$bad=$data;$bad['utensils'][0]['code']='fork';reject($bad,'unknown utensil');
$bad=$tea;$bad['drink_id']=$t;reject(['items'=>[$bad]],'no drink on standalone');
$pdo->exec("UPDATE food_items SET is_active=0 WHERE id=$t");reject($data,'inactive included drink');ok(quote(['items'=>[$none]])['total_amount']===150,'no drink when tea unavailable');ok(quote(['items'=>[$milk]])['total_amount']===340,'milk remains paid');
$pdo->exec("UPDATE food_items SET is_active=0 WHERE id=$m");ok(quote(['items'=>[$none]])['total_amount']===150,'both drinks unavailable');
$pdo->exec("UPDATE food_items SET is_active=1 WHERE id IN ($t,$m)");
// Historical snapshots survive changes and deletion.
$pdo->exec("INSERT INTO orders(delivery_location,subtotal,discount_amount,total_amount) VALUES ('Legacy',150,15,135)");$oid=$pdo->lastInsertId();
$pdo->exec("INSERT INTO order_items(order_id,food_item_id,food_name,unit_price,quantity,drink_food_item_id,drink_name,drink_upgrade_unit_price,drink_choice) VALUES ($oid,1,'Historic meal',150,1,$t,'Historic tea',0,'drink')");
$pdo->exec("DELETE FROM food_items WHERE id=$t");tb_migrate($pdo,$db);
ok((int)$pdo->query("SELECT COUNT(*) FROM food_items WHERE id=$t")->fetchColumn()===0,'deleted seed not recreated');
$r=$pdo->query("SELECT * FROM order_items WHERE order_id=$oid")->fetch();ok($r['drink_food_item_id']===null && $r['drink_name']==='Historic tea','deleted drink snapshot');
ok((float)$pdo->query("SELECT total_amount FROM orders WHERE id=$oid")->fetchColumn()===135.0,'historical discount preserved');
// Restore a fresh isolated menu for browser/HTTP testing, with no production access.
$pdo->exec("DELETE FROM ordering_seeds WHERE code='b1-black-tea'");tb_migrate($pdo,$db);
echo "PASS B1 database checks complete\n";
