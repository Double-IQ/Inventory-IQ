<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function iq_service_date_valid(mixed $value, bool $required = false): ?string
{
    if ($value === null || $value === '') {
        if ($required) iq_json(['error' => 'Enter a service date.'], 422);
        return null;
    }
    if (!is_string($value)) iq_json(['error' => 'Enter a valid date.'], 422);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) iq_json(['error' => 'Enter a valid date.'], 422);
    return $value;
}

if ($method === 'GET') {
    $records = $db->query("SELECT s.id,s.item_id,s.service_type,s.service_date,s.provider,
        s.cost_minor,s.currency,s.next_due_date,s.notes,s.created_at,
        i.name AS item_name,i.brand,i.model,i.uuid,
        CASE WHEN s.next_due_date IS NULL THEN NULL
             ELSE CAST(julianday(s.next_due_date)-julianday(date('now')) AS INTEGER) END AS days_to_due
        FROM item_service_records s
        INNER JOIN items i ON i.id=s.item_id
        WHERE i.archived_at IS NULL
        ORDER BY s.service_date DESC,s.id DESC
        LIMIT 2000")->fetchAll();
    $items = $db->query("SELECT id,name,brand,model FROM items
        WHERE archived_at IS NULL ORDER BY name COLLATE NOCASE")->fetchAll();
    $summary = ['records'=>count($records),'upcoming'=>0,'overdue'=>0];
    foreach ($records as $record) {
        if ($record['days_to_due'] !== null) {
            if ((int)$record['days_to_due'] < 0) $summary['overdue']++;
            elseif ((int)$record['days_to_due'] <= 30) $summary['upcoming']++;
        }
    }
    iq_json(['records'=>$records,'items'=>$items,'summary'=>$summary]);
}

if ($method !== 'POST') iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$data=iq_body();
$itemId=filter_var($data['item_id']??0,FILTER_VALIDATE_INT);
if (!$itemId || $itemId<1) iq_json(['error'=>'Choose an inventory item.'],422);
$itemStmt=$db->prepare('SELECT id,name FROM items WHERE id=? AND archived_at IS NULL');
$itemStmt->execute([$itemId]);
$item=$itemStmt->fetch();
if (!$item) iq_json(['error'=>'Inventory item not found.'],404);

$type=strtolower(trim((string)($data['service_type']??'service')));
$allowed=['service','repair','inspection','cleaning','upgrade','other'];
if (!in_array($type,$allowed,true)) iq_json(['error'=>'Choose a valid service type.'],422);
$date=iq_service_date_valid($data['service_date']??null,true);
$nextDue=iq_service_date_valid($data['next_due_date']??null);
$provider=iq_text($data['provider']??null,160);
$notes=iq_text($data['notes']??null,2000);
$cost=null;
$currency=strtoupper(trim((string)($data['currency']??'ZAR')));
if (!preg_match('/^[A-Z]{3}$/',$currency)) iq_json(['error'=>'Enter a valid three-letter currency code.'],422);
if (($data['cost']??'')!=='') {
    if (!is_numeric($data['cost']) || (float)$data['cost']<0 || (float)$data['cost']>999999999999) {
        iq_json(['error'=>'Enter a valid non-negative service cost.'],422);
    }
    $cost=(int)round((float)$data['cost']*100);
}

$db->beginTransaction();
try {
    $stmt=$db->prepare('INSERT INTO item_service_records(item_id,service_type,service_date,provider,cost_minor,currency,next_due_date,notes) VALUES(?,?,?,?,?,?,?,?)');
    $stmt->execute([$itemId,$type,$date,$provider,$cost,$currency,$nextDue,$notes]);
    $details=json_encode(['service_type'=>$type,'service_date'=>$date,'provider'=>$provider,'cost_minor'=>$cost,'currency'=>$currency,'next_due_date'=>$nextDue],JSON_THROW_ON_ERROR);
    $db->prepare('INSERT INTO item_events(item_id,event_type,summary,details_json) VALUES(?,?,?,?)')
       ->execute([$itemId,'service','Service record added: '.ucfirst($type),$details]);
    $db->commit();
} catch(Throwable $error) {
    $db->rollBack();
    throw $error;
}
iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId()],201);
