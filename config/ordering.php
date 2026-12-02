<?php
declare(strict_types=1);
function tb_order_options(PDO $pdo, bool $lock=false): array {
    $suffix=$lock ? ' FOR UPDATE' : '';
    $drinks=$pdo->query("SELECT f.id,f.name,d.upgrade_price,d.is_default FROM food_items f JOIN drink_options d ON d.food_item_id=f.id WHERE f.category='drinks' AND f.is_active=1 AND d.is_active=1 ORDER BY f.id".$suffix)->fetchAll();
    foreach($drinks as &$d) { $d['id']=(int)$d['id']; $d['upgrade_price']=tb_whole_price($d['upgrade_price']); $d['is_default']=(bool)$d['is_default']; } unset($d);
    $utensils=$pdo->query('SELECT code,name,price,max_quantity FROM utensils WHERE is_active=1 ORDER BY code'.($lock ? ' FOR SHARE' : ''))->fetchAll();
    foreach($utensils as &$u) { $u['price']=tb_whole_price($u['price']); $u['max_quantity']=(int)$u['max_quantity']; } unset($u);
    return ['drink_options'=>$drinks,'utensils'=>$utensils,'pricing_version'=>2];
}
function tb_whole_price(mixed $v): int {
    if(!preg_match('/\A\d+(?:\.00)?\z/',(string)$v) || (float)$v>99999999) throw new RuntimeException('Invalid price configuration.');
    return (int)$v;
}
class TbOrderError extends RuntimeException {
    public function __construct(string $message, public string $reason='INVALID_ORDER', public int $status=422) { parent::__construct($message); }
}
function tb_quote(PDO $pdo,array $data): array {
    if(array_key_exists('student_discount',$data)) throw new TbOrderError('Student discounts are no longer available. Please refresh and review your order.','STUDENT_DISCOUNT_REMOVED');
    $items=$data['items']??null; $utensils=$data['utensils']??[];
    if(!is_array($items)||!array_is_list($items)||!count($items)||count($items)>300||!is_array($utensils)||!array_is_list($utensils)) throw new TbOrderError('Invalid order items.');
    $options=tb_order_options($pdo,true);
    $drinks=array_column($options['drink_options'],null,'id'); $tools=array_column($options['utensils'],null,'code');
    $lookup=$pdo->prepare('SELECT id,name,price,category FROM food_items WHERE id=? AND is_active=1 FOR UPDATE');
    $seen=$counts=$lines=$toolLines=[]; $subtotal=$upgrades=$toolTotal=0;
    foreach($items as $i) {
        if(!is_array($i)||!is_int($i['id']??null)||$i['id']<1||!is_int($i['quantity']??null)||$i['quantity']<1||$i['quantity']>99||!is_int($i['expected_price']??null)) throw new TbOrderError('Invalid item quantity or price.');
        if(!array_key_exists('drink_id',$i)) throw new TbOrderError('Please confirm drink choices.','ORDER_OPTIONS_CHANGED',409);
        $drink=$i['drink_id'];
        if($drink!==null && (!is_int($drink)||$drink<1)) throw new TbOrderError('Invalid drink.');
        $key=$i['id'].':'.($drink??'none');
        $counts[$i['id']]=($counts[$i['id']]??0)+$i['quantity'];
        if(isset($seen[$key])||$counts[$i['id']]>99) throw new TbOrderError('Duplicate combination or excessive quantity.');
        $seen[$key]=true; $lookup->execute([$i['id']]); $food=$lookup->fetch();
        if(!$food) throw new TbOrderError('An item is unavailable. Please update your cart.','ITEM_UNAVAILABLE');
        if($drink!==null && ($food['category']!=='meals'||!isset($drinks[$drink]))) throw new TbOrderError('Your selected drink is unavailable. Please choose again.','DRINK_UNAVAILABLE');
        $price=tb_whole_price($food['price']); $upgrade=$drink===null?0:$drinks[$drink]['upgrade_price'];
        if($price!==$i['expected_price'] || !is_int($i['expected_drink_upgrade_price']??null) || $upgrade!==$i['expected_drink_upgrade_price']) throw new TbOrderError('Prices have changed. Please refresh and review your order.','ORDER_OPTIONS_CHANGED',409);
        $qty=$i['quantity']; $subtotal+=($price+$upgrade)*$qty; $upgrades+=$upgrade*$qty;
        $lines[]=['id'=>$i['id'],'name'=>$food['name'],'unit_price'=>$price,'quantity'=>$qty,'drink_id'=>$drink,'drink_name'=>$drink===null?null:$drinks[$drink]['name'],'drink_upgrade_unit_price'=>$upgrade,'drink_choice'=>$food['category']==='meals'?($drink===null?'none':'drink'):null];
    }
    $seen=[];
    foreach($utensils as $u) {
        if(!is_array($u)||!is_string($u['code']??null)||!isset($tools[$u['code']])||isset($seen[$u['code']])||!is_int($u['quantity']??null)||$u['quantity']<0||$u['quantity']>min(10,$tools[$u['code']]['max_quantity'])) throw new TbOrderError('Invalid or unavailable utensil.');
        $seen[$u['code']]=true; $tool=$tools[$u['code']];
        if(!is_int($u['expected_price']??null)||$u['expected_price']!==$tool['price']) throw new TbOrderError('Utensil prices changed. Please review again.','ORDER_OPTIONS_CHANGED',409);
        if(!$u['quantity']) continue;
        $toolTotal+=$tool['price']*$u['quantity'];
        $toolLines[]=['code'=>$u['code'],'name'=>$tool['name'],'unit_price'=>$tool['price'],'quantity'=>$u['quantity']];
    }
    $subtotal+=$toolTotal;
    if($subtotal>99999999) throw new TbOrderError('Order total exceeds the supported limit.');
    return ['items'=>$lines,'utensils'=>$toolLines,'subtotal'=>$subtotal,'drink_upgrade_amount'=>$upgrades,'utensil_amount'=>$toolTotal,'total_amount'=>$subtotal];
}
