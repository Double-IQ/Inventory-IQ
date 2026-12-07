<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db = inventory_iq_database();
iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $uuid = trim((string)($_GET['uuid'] ?? ''));
    if ($uuid !== '') {
        $box = $db->prepare("SELECT id,uuid,name,parent_id,location_type FROM locations WHERE uuid=? AND location_type='box' LIMIT 1");
        $box->execute([$uuid]);
        $record = $box->fetch();
        if (!$record) iq_json(['error'=>'Storage box not found.'],404);
        $items = $db->prepare("SELECT i.id,i.uuid,i.name,i.brand,i.model,i.quantity,i.condition_label,i.serial_number,i.estimated_value_minor,i.value_currency
            FROM items i WHERE i.location_id=? AND i.archived_at IS NULL ORDER BY i.name COLLATE NOCASE");
        $items->execute([(int)$record['id']]);
        iq_json(['box'=>$record,'items'=>$items->fetchAll()]);
    }
    $boxes = $db->query("SELECT b.id,b.uuid,b.name,b.parent_id,p.name AS parent_name,
        (SELECT COUNT(*) FROM items i WHERE i.location_id=b.id AND i.archived_at IS NULL) AS item_count
        FROM locations b LEFT JOIN locations p ON p.id=b.parent_id
        WHERE b.location_type='box' ORDER BY b.name COLLATE NOCASE")->fetchAll();
    iq_json(['boxes'=>$boxes]);
}

if (!in_array($method,['POST','PATCH','DELETE'],true)) iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$data=iq_body();

if ($method==='POST') {
    $name=iq_text($data['name']??null,100);
    if (!$name) iq_json(['error'=>'Enter a name for this box.'],422);
    $parent=($data['parent_id']??'')!==''&&$data['parent_id']!==null?filter_var($data['parent_id'],FILTER_VALIDATE_INT):null;
    if ($parent!==null && (!$parent || $parent<1)) iq_json(['error'=>'Choose a valid parent location.'],422);
    if ($parent!==null) {
        $check=$db->prepare('SELECT id FROM locations WHERE id=?');
        $check->execute([$parent]);
        if (!$check->fetchColumn()) iq_json(['error'=>'The selected parent location does not exist.'],422);
    }
    $duplicate=$db->prepare("SELECT id FROM locations WHERE name=? AND ((parent_id IS NULL AND ? IS NULL) OR parent_id=?) LIMIT 1");
    $duplicate->execute([$name,$parent,$parent]);
    if ($duplicate->fetchColumn()) iq_json(['error'=>'A location or box with that name already exists here.'],409);
    $uuid=bin2hex(random_bytes(16));
    $insert=$db->prepare("INSERT INTO locations(parent_id,name,location_type,notes,uuid) VALUES(?,?,'box',?,?)");
    $insert->execute([$parent,$name,iq_text($data['notes']??null,1000),$uuid]);
    iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId(),'uuid'=>$uuid],201);
}

$id=filter_var($data['id']??0,FILTER_VALIDATE_INT);
if (!$id || $id<1) iq_json(['error'=>'A valid box is required.'],400);
$find=$db->prepare("SELECT id FROM locations WHERE id=? AND location_type='box'");
$find->execute([$id]);
if (!$find->fetchColumn()) iq_json(['error'=>'Storage box not found.'],404);
if ($method==='DELETE') {
    $children=$db->prepare('SELECT COUNT(*) FROM locations WHERE parent_id=?');
    $children->execute([$id]);
    $items=$db->prepare('SELECT COUNT(*) FROM items WHERE location_id=? AND archived_at IS NULL');
    $items->execute([$id]);
    if ((int)$children->fetchColumn()>0 || (int)$items->fetchColumn()>0) {
        iq_json(['error'=>'Move the contents and child locations before deleting this box.'],409);
    }
    $db->prepare('DELETE FROM locations WHERE id=?')->execute([$id]);
    iq_json(['ok'=>true]);
}
$name=iq_text($data['name']??null,100);
if (!$name) iq_json(['error'=>'Enter a name for this box.'],422);
$db->prepare('UPDATE locations SET name=? WHERE id=?')->execute([$name,$id]);
iq_json(['ok'=>true]);
