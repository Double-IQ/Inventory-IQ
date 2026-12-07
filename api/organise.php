<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db = inventory_iq_database();
iq_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$kind = (string)($_GET['kind'] ?? 'categories');
$tables = ['categories'=>'categories','locations'=>'locations','folders'=>'folders'];
if (!isset($tables[$kind])) iq_json(['error'=>'Unknown organisation type.'],400);
$table = $tables[$kind];

if ($method === 'GET') {
    $rows = $db->query("WITH RECURSIVE tree(id,parent_id,name,depth,path,visited) AS (
      SELECT id,parent_id,name,0,name,printf('/%d/',id) FROM {$table} WHERE parent_id IS NULL
      UNION ALL
      SELECT child.id,child.parent_id,child.name,parent.depth+1,parent.path || ' / ' || child.name,
             parent.visited || printf('%d/',child.id)
      FROM {$table} child JOIN tree parent ON child.parent_id=parent.id
      WHERE instr(parent.visited,printf('/%d/',child.id))=0
    ) SELECT tree.id,tree.parent_id,tree.name,tree.depth,tree.path" . ($kind === 'locations' ? ", l.location_type, l.uuid" : "") . " FROM tree" . ($kind === 'locations' ? " JOIN locations l ON l.id=tree.id" : "") . " ORDER BY tree.path COLLATE NOCASE")->fetchAll();
    iq_json(['items'=>$rows]);
}

if (!in_array($method,['POST','PATCH','DELETE'],true)) iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$data = iq_body();
$id = filter_var($data['id'] ?? $_GET['id'] ?? 0,FILTER_VALIDATE_INT);
if ($method !== 'POST' && (!$id || $id < 1)) iq_json(['error'=>'A valid organisation entry is required.'],400);

if ($method === 'DELETE') {
    $entry=$db->prepare("SELECT id FROM {$table} WHERE id=?");
    $entry->execute([$id]);
    if (!$entry->fetchColumn()) iq_json(['error'=>'This entry no longer exists.'],404);
    $children=$db->prepare("SELECT COUNT(*) FROM {$table} WHERE parent_id=?");
    $children->execute([$id]);
    if ((int)$children->fetchColumn()>0) iq_json(['error'=>'Move or delete the child entries first. This entry has not been deleted.'],409);
    $itemColumn=['categories'=>'category_id','folders'=>'folder_id','locations'=>'location_id'][$kind];
    $used=$db->prepare("SELECT COUNT(*) FROM items WHERE {$itemColumn}=?");
    $used->execute([$id]);
    if ((int)$used->fetchColumn()>0) iq_json(['error'=>'This entry is assigned to inventory items. Reassign those items before deleting it. No inventory data was changed.'],409);
    $db->prepare("DELETE FROM {$table} WHERE id=?")->execute([$id]);
    iq_json(['ok'=>true]);
}

$name=iq_text($data['name']??null,100);
if (!$name) iq_json(['error'=>'A name is required.'],422);
$parent=($data['parent_id']??'')!==''&&$data['parent_id']!==null?filter_var($data['parent_id'],FILTER_VALIDATE_INT):null;
if ($parent!==null&&(!$parent||$parent<1)) iq_json(['error'=>'Choose a valid parent.'],422);
if ($parent!==null) {
    $check=$db->prepare("SELECT id FROM {$table} WHERE id=?");
    $check->execute([$parent]);
    if (!$check->fetchColumn()) iq_json(['error'=>'The selected parent no longer exists.'],422);
}
if ($method==='PATCH') {
    $current=$db->prepare("SELECT id FROM {$table} WHERE id=?");
    $current->execute([$id]);
    if (!$current->fetchColumn()) iq_json(['error'=>'This entry no longer exists.'],404);
    if ($parent===(int)$id) iq_json(['error'=>'An entry cannot be its own parent.'],422);
    if ($parent!==null) {
        $cycle=$db->prepare("WITH RECURSIVE descendants(id) AS (SELECT id FROM {$table} WHERE parent_id=? UNION SELECT child.id FROM {$table} child JOIN descendants d ON child.parent_id=d.id) SELECT 1 FROM descendants WHERE id=? LIMIT 1");
        $cycle->execute([$id,$parent]);
        if ($cycle->fetchColumn()) iq_json(['error'=>'An entry cannot be moved inside one of its own descendants.'],422);
    }
}
$duplicate=$db->prepare("SELECT id FROM {$table} WHERE name=? AND ((parent_id IS NULL AND ? IS NULL) OR parent_id=?) AND id<>COALESCE(?,0) LIMIT 1");
$duplicate->execute([$name,$parent,$parent,$method==='PATCH'?$id:null]);
if ($duplicate->fetchColumn()) iq_json(['error'=>'An entry with that name already exists at this level.'],409);

if ($method==='POST') {
    if ($kind==='categories') {
        $stmt=$db->prepare('INSERT INTO categories(parent_id,name,icon) VALUES(?,?,?)');
        $stmt->execute([$parent,$name,iq_text($data['icon']??null,30)]);
    } elseif ($kind==='locations') {
        $stmt=$db->prepare('INSERT INTO locations(parent_id,name,location_type,notes) VALUES(?,?,?,?)');
        $stmt->execute([$parent,$name,iq_text($data['location_type']??'other',30)??'other',iq_text($data['notes']??null,1000)]);
    } else {
        $stmt=$db->prepare('INSERT INTO folders(parent_id,name,description) VALUES(?,?,?)');
        $stmt->execute([$parent,$name,iq_text($data['description']??null,1000)]);
    }
    iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId()],201);
}
$db->prepare("UPDATE {$table} SET name=?,parent_id=? WHERE id=?")->execute([$name,$parent,$id]);
iq_json(['ok'=>true]);
