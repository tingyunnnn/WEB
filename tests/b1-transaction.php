<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/database/tools.php';
$i=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if(($i['port']??3306)===3306 || !preg_match('/\Atbadmin[0-9a-f]+\z/',$i['database']??'')) throw new RuntimeException('Isolated DB required.');
$p=tb_admin_connection($i);$p->exec('USE `'.$i['database'].'`');
if(($i['action']??'')==='fail') $p->exec("CREATE TRIGGER b1_fail_utensils BEFORE INSERT ON order_utensils FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='B1 test failure'");
if(($i['action']??'')==='restore') $p->exec('DROP TRIGGER b1_fail_utensils');
echo json_encode(['orders'=>(int)$p->query('SELECT COUNT(*) FROM orders')->fetchColumn(),'items'=>(int)$p->query('SELECT COUNT(*) FROM order_items')->fetchColumn(),'utensils'=>(int)$p->query('SELECT COUNT(*) FROM order_utensils')->fetchColumn()]);
