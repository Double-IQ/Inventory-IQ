<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $itemId = filter_var($_GET['item_id'] ?? 0, FILTER_VALIDATE_INT);
    if (isset($_GET['item_id']) && (!$itemId || $itemId < 1)) {
        iq_json(['error'=>'A valid item ID is required.'],400);
    }
    $sql = "SELECT v.id, v.item_id, v.value_minor, v.currency, v.valuation_date, v.notes, v.created_at,
                   i.name AS item_name, i.brand, i.model
            FROM item_valuations v
            INNER JOIN items i ON i.id=v.item_id
            WHERE i.archived_at IS NULL";
    $params = [];
    if ($itemId) { $sql .= " AND v.item_id=?"; $params[] = $itemId; }
    $sql .= " ORDER BY v.valuation_date DESC, v.id DESC LIMIT 2000";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    $items = $db->query("SELECT id, name, brand, model, estimated_value_minor, value_currency
                         FROM items WHERE archived_at IS NULL ORDER BY name COLLATE NOCASE")->fetchAll();
    iq_json(['valuations'=>$records, 'items'=>$items, 'total'=>count($records)]);
}

if ($method !== 'POST') iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$data = iq_body();
$itemId = filter_var($data['item_id'] ?? 0, FILTER_VALIDATE_INT);
if (!$itemId || $itemId < 1) iq_json(['error'=>'Choose a valid inventory item.'],422);
$itemStmt = $db->prepare('SELECT id,name FROM items WHERE id=? AND archived_at IS NULL');
$itemStmt->execute([$itemId]);
$item = $itemStmt->fetch();
if (!$item) iq_json(['error'=>'Inventory item not found.'],404);

$value = $data['value'] ?? null;
if ($value === null || $value === '' || !is_numeric($value) || (float)$value < 0 || (float)$value > 999999999999) {
    iq_json(['error'=>'Enter a valid non-negative valuation.'],422);
}
$currency = strtoupper(trim((string)($data['currency'] ?? 'ZAR')));
if (!preg_match('/^[A-Z]{3}$/',$currency)) iq_json(['error'=>'Enter a valid three-letter currency code.'],422);
$date = trim((string)($data['valuation_date'] ?? date('Y-m-d')));
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d',$date);
if (!$parsed || $parsed->format('Y-m-d') !== $date) iq_json(['error'=>'Enter a valid valuation date.'],422);
$notes = iq_text($data['notes'] ?? null,1000);
$minor = (int)round((float)$value*100);

$db->beginTransaction();
try {
    $stmt=$db->prepare('INSERT INTO item_valuations(item_id,value_minor,currency,valuation_date,notes) VALUES(?,?,?,?,?)');
    $stmt->execute([$itemId,$minor,$currency,$date,$notes]);
    $db->prepare('UPDATE items SET estimated_value_minor=?,value_currency=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$minor,$currency,$itemId]);
    $db->prepare('INSERT INTO item_events(item_id,event_type,summary,details_json) VALUES(?,?,?,?)')
       ->execute([$itemId,'valued','Estimated value recorded',json_encode(['value_minor'=>$minor,'currency'=>$currency,'valuation_date'=>$date],JSON_THROW_ON_ERROR)]);
    $db->commit();
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}
iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId()],201);
