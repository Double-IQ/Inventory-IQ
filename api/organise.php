<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db = inventory_iq_database();
iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$kind = (string)($_GET['kind'] ?? 'categories');
if (!in_array($kind, ['categories','locations','folders'], true)) iq_json(['error'=>'Unknown organisation type.'],400);
$table = $kind;

if ($method === 'GET') {
    if ($kind === 'locations') {
        $rows = $db->query("WITH RECURSIVE tree(id,parent_id,name,location_type,notes,depth,path) AS (
          SELECT id,parent_id,name,location_type,notes,0,name FROM locations WHERE parent_id IS NULL
          UNION ALL
          SELECT l.id,l.parent_id,l.name,l.location_type,l.notes,t.depth+1,t.path || ' / ' || l.name
          FROM locations l JOIN tree t ON l.parent_id=t.id
        ) SELECT id,parent_id,name,location_type,notes,depth,path FROM tree ORDER BY path COLLATE NOCASE")->fetchAll();
        iq_json(['items'=>$rows]);
    }
    $rows = $db->query("SELECT * FROM {$table} ORDER BY name COLLATE NOCASE")->fetchAll();
    iq_json(['items'=>$rows]);
}

if ($method !== 'POST') iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$data = iq_body();
$name = iq_text($data['name'] ?? null,100);
if (!$name) iq_json(['error'=>'A name is required.'],422);
$parent = ($data['parent_id'] ?? '') !== '' && $data['parent_id'] !== null ? filter_var($data['parent_id'],FILTER_VALIDATE_INT) : null;
if ($parent !== null && (!$parent || $parent < 1)) iq_json(['error'=>'Choose a valid parent.'],422);
if ($parent !== null) {
    $check = $db->prepare("SELECT id FROM {$table} WHERE id=?");
    $check->execute([$parent]);
    if (!$check->fetchColumn()) iq_json(['error'=>'The parent location no longer exists.'],422);
}
if ($kind === 'categories') {
    $stmt=$db->prepare('INSERT INTO categories(parent_id,name,icon) VALUES(?,?,?)');
    $stmt->execute([$parent,$name,iq_text($data['icon']??null,30)]);
} elseif ($kind === 'locations') {
    $type=iq_text($data['location_type']??'other',30)??'other';
    $stmt=$db->prepare('INSERT INTO locations(parent_id,name,location_type,notes) VALUES(?,?,?,?)');
    $stmt->execute([$parent,$name,$type,iq_text($data['notes']??null,1000)]);
} else {
    $stmt=$db->prepare('INSERT INTO folders(parent_id,name,description) VALUES(?,?,?)');
    $stmt->execute([$parent,$name,iq_text($data['description']??null,1000)]);
}
iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId()],201);
