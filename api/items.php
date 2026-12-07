<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
$userId = iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $sql = "SELECT i.*, c.name AS category_name, l.name AS location_name, f.name AS folder_name,
      (SELECT COUNT(*) FROM item_photos p WHERE p.item_id=i.id) AS photo_count,
      (SELECT COUNT(*) FROM item_documents d WHERE d.item_id=i.id) AS document_count
      FROM items i LEFT JOIN categories c ON c.id=i.category_id
      LEFT JOIN locations l ON l.id=i.location_id LEFT JOIN folders f ON f.id=i.folder_id
      WHERE i.archived_at IS NULL";
    $params = [];
    if ($q !== '') {
        $sql .= " AND (i.name LIKE ? ESCAPE '\\' OR i.brand LIKE ? ESCAPE '\\' OR i.model LIKE ? ESCAPE '\\' OR i.serial_number LIKE ? ESCAPE '\\' OR i.barcode LIKE ? ESCAPE '\\')";
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $params = array_fill(0, 5, $like);
    }
    $sql .= ' ORDER BY i.updated_at DESC, i.id DESC LIMIT 500';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    $summary = $db->query("SELECT COUNT(*) AS item_count, COALESCE(SUM(quantity),0) AS total_quantity
      FROM items WHERE archived_at IS NULL")->fetch();
    $summary['value_totals'] = $db->query("SELECT value_currency AS currency,
      COALESCE(SUM(estimated_value_minor * quantity),0) AS total_minor
      FROM items WHERE archived_at IS NULL AND estimated_value_minor IS NOT NULL
      GROUP BY value_currency ORDER BY value_currency")->fetchAll();
    iq_json(['items' => $items, 'summary' => $summary]);
}

if (!in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) iq_json(['error' => 'Method not allowed.'], 405);
iq_require_csrf();

$validDate = static function(mixed $value): bool {
    if ($value === null || $value === '') return true;
    if (!is_string($value) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value)) return false;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};
$validReference = static function(string $table, mixed $value) use ($db): bool {
    if ($value === null || $value === '') return true;
    if (!in_array($table, ['categories', 'folders', 'locations'], true)) return false;
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) return false;
    $stmt = $db->prepare('SELECT 1 FROM ' . $table . ' WHERE id=?');
    $stmt->execute([$id]);
    return (bool)$stmt->fetchColumn();
};

if ($method === 'POST') {
    $data = iq_body();
    $name = iq_text($data['name'] ?? null, 160);
    if (!$name) iq_json(['error' => 'An item name is required.'], 422);
    $quantity = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_FLOAT);
    if ($quantity === false || $quantity < 0 || $quantity > 100000000) iq_json(['error' => 'Enter a valid quantity.'], 422);
    $currency = strtoupper((string)($data['currency'] ?? 'ZAR'));
    if (!preg_match('/^[A-Z]{3}$/', $currency)) iq_json(['error' => 'Enter a valid three-letter currency code.'], 422);
    foreach (['category_id'=>'categories','folder_id'=>'folders','location_id'=>'locations'] as $field=>$table) {
        if (!$validReference($table, $data[$field] ?? null)) iq_json(['error' => 'One of the selected organisation entries is invalid.'], 422);
    }
    foreach (['purchase_date','warranty_until'] as $field) {
        if (!$validDate($data[$field] ?? null)) iq_json(['error' => 'Enter dates in YYYY-MM-DD format.'], 422);
    }
    foreach (['purchase_price','estimated_value'] as $field) {
        $value = $data[$field] ?? null;
        if ($value !== null && $value !== '' && (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 9999999999.99)) {
            iq_json(['error' => 'Enter a valid non-negative monetary amount.'], 422);
        }
    }
    $money = static function(mixed $value): ?int {
        if ($value === null || $value === '') return null;
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 9999999999.99) return null;
        return (int)round((float)$value * 100);
    };
    $uuid = bin2hex(random_bytes(16));
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("INSERT INTO items(uuid,name,description,category_id,folder_id,location_id,brand,model,serial_number,barcode,condition_label,quantity,purchase_date,purchase_price_minor,purchase_currency,estimated_value_minor,value_currency,warranty_until)
          VALUES(:uuid,:name,:description,:category_id,:folder_id,:location_id,:brand,:model,:serial_number,:barcode,:condition_label,:quantity,:purchase_date,:purchase_price_minor,:purchase_currency,:estimated_value_minor,:value_currency,:warranty_until)");
        $stmt->execute([
          ':uuid'=>$uuid, ':name'=>$name, ':description'=>iq_text($data['description']??null,4000),
          ':category_id'=>($data['category_id']??'')!==''?(int)$data['category_id']:null,
          ':folder_id'=>($data['folder_id']??'')!==''?(int)$data['folder_id']:null,
          ':location_id'=>($data['location_id']??'')!==''?(int)$data['location_id']:null,
          ':brand'=>iq_text($data['brand']??null,120), ':model'=>iq_text($data['model']??null,120),
          ':serial_number'=>iq_text($data['serial_number']??null,160), ':barcode'=>iq_text($data['barcode']??null,160),
          ':condition_label'=>iq_text($data['condition_label']??null,40), ':quantity'=>$quantity,
          ':purchase_date'=>iq_text($data['purchase_date']??null,10), ':purchase_price_minor'=>$money($data['purchase_price']??null),
          ':purchase_currency'=>$currency, ':estimated_value_minor'=>$money($data['estimated_value']??null),
          ':value_currency'=>$currency, ':warranty_until'=>iq_text($data['warranty_until']??null,10)
        ]);
        $id = (int)$db->lastInsertId();
        $createdValue = $db->prepare('SELECT estimated_value_minor,value_currency FROM items WHERE id=?');
        $createdValue->execute([$id]);
        $initialValue = $createdValue->fetch();
        if ($initialValue && $initialValue['estimated_value_minor'] !== null) {
            $db->prepare('INSERT INTO item_valuations(item_id,value_minor,currency,valuation_date,notes) VALUES(?,?,?,?,?)')
               ->execute([$id,(int)$initialValue['estimated_value_minor'],$initialValue['value_currency'] ?: 'ZAR',date('Y-m-d'),'Initial estimated value']);
        }
        $event = $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)');
        $event->execute([$id,'created','Item added to personal inventory']);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    iq_json(['ok'=>true,'id'=>$id,'uuid'=>$uuid],201);
}

$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
if (!$id || $id < 1) iq_json(['error' => 'A valid item ID is required.'], 400);
$exists = $db->prepare('SELECT id FROM items WHERE id=? AND archived_at IS NULL');
$exists->execute([$id]);
if (!$exists->fetchColumn()) iq_json(['error'=>'Item not found.'],404);

if ($method === 'DELETE') {
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE items SET archived_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$id]);
        $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$id,'archived','Item archived']);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    iq_json(['ok'=>true]);
}

$data = iq_body();
$fields = [
 'name'=>['name',160], 'description'=>['description',4000], 'brand'=>['brand',120],
 'model'=>['model',120], 'serial_number'=>['serial_number',160], 'barcode'=>['barcode',160],
 'condition_label'=>['condition_label',40], 'purchase_date'=>['purchase_date',10], 'warranty_until'=>['warranty_until',10]
];
$sets=[];$params=[];
foreach($fields as $input=>$config){if(array_key_exists($input,$data)){if($input==='name'&&!iq_text($data[$input],160))iq_json(['error'=>'Item name cannot be empty.'],422);if(in_array($input,['purchase_date','warranty_until'],true)&&!$validDate($data[$input]))iq_json(['error'=>'Enter dates in YYYY-MM-DD format.'],422);$sets[]=$config[0].'=?';$params[]=iq_text($data[$input],$config[1]);}}
foreach(['category_id','folder_id','location_id'] as $field){if(array_key_exists($field,$data)){$table=['category_id'=>'categories','folder_id'=>'folders','location_id'=>'locations'][$field];if(!$validReference($table,$data[$field]))iq_json(['error'=>'One of the selected organisation entries is invalid.'],422);$sets[]=$field.'=?';$params[]=$data[$field]!==null&&$data[$field]!==''?(int)$data[$field]:null;}}
if(array_key_exists('quantity',$data)){if(!is_numeric($data['quantity'])||!is_finite((float)$data['quantity'])||(float)$data['quantity']<0||(float)$data['quantity']>100000000)iq_json(['error'=>'Invalid quantity.'],422);$sets[]='quantity=?';$params[]=(float)$data['quantity'];}
foreach(['purchase_price'=>'purchase_price_minor','estimated_value'=>'estimated_value_minor'] as $input=>$column){if(array_key_exists($input,$data)){$v=$data[$input];if($v===''||$v===null){$minor=null;}elseif(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>9999999999.99){iq_json(['error'=>'Invalid monetary value.'],422);}else{$minor=(int)round((float)$v*100);}$sets[]=$column.'=?';$params[]=$minor;}}
if(array_key_exists('currency',$data)){ $currency=strtoupper((string)$data['currency']);if(!preg_match('/^[A-Z]{3}$/',$currency))iq_json(['error'=>'Invalid currency code.'],422);$sets[]='purchase_currency=?';$params[]=$currency;$sets[]='value_currency=?';$params[]=$currency;}
if(!$sets)iq_json(['error'=>'No editable fields were supplied.'],422);
$sets[]='updated_at=CURRENT_TIMESTAMP';$params[]=$id;
$db->beginTransaction();
try {
    $beforeStmt = $db->prepare('SELECT estimated_value_minor,value_currency FROM items WHERE id=?');
    $beforeStmt->execute([$id]);
    $beforeValue = $beforeStmt->fetch();
    $db->prepare('UPDATE items SET '.implode(',',$sets).' WHERE id=?')->execute($params);
    $afterStmt = $db->prepare('SELECT estimated_value_minor,value_currency FROM items WHERE id=?');
    $afterStmt->execute([$id]);
    $afterValue = $afterStmt->fetch();
    if ($afterValue && $afterValue['estimated_value_minor'] !== null &&
        ($beforeValue['estimated_value_minor'] !== $afterValue['estimated_value_minor'] || $beforeValue['value_currency'] !== $afterValue['value_currency'])) {
        $db->prepare('INSERT INTO item_valuations(item_id,value_minor,currency,valuation_date,notes) VALUES(?,?,?,?,?)')
           ->execute([$id,(int)$afterValue['estimated_value_minor'],$afterValue['value_currency'] ?: 'ZAR',date('Y-m-d'),'Updated from item details']);
    }
    $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$id,'updated','Item details updated']);
    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    throw $error;
}
iq_json(['ok'=>true]);
