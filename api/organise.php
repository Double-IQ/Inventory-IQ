<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db=inventory_iq_database();iq_require_user();
$method=$_SERVER['REQUEST_METHOD']??'GET';
$kind=(string)($_GET['kind']??'categories');
if(!in_array($kind,['categories','locations','folders'],true))iq_json(['error'=>'Unknown organisation type.'],400);
$table=$kind;
if($method==='GET'){
  $rows=$db->query("SELECT * FROM {$table} ORDER BY name COLLATE NOCASE")->fetchAll();
  iq_json(['items'=>$rows]);
}
if($method!=='POST')iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();$data=iq_body();$name=iq_text($data['name']??null,100);
if(!$name)iq_json(['error'=>'A name is required.'],422);
$parent=($data['parent_id']??'')!==''?(int)$data['parent_id']:null;
if($kind==='categories'){$stmt=$db->prepare('INSERT INTO categories(parent_id,name,icon) VALUES(?,?,?)');$stmt->execute([$parent,$name,iq_text($data['icon']??null,30)]);}
elseif($kind==='locations'){$type=iq_text($data['location_type']??'other',30)??'other';$stmt=$db->prepare('INSERT INTO locations(parent_id,name,location_type,notes) VALUES(?,?,?,?)');$stmt->execute([$parent,$name,$type,iq_text($data['notes']??null,1000)]);}
else{$stmt=$db->prepare('INSERT INTO folders(parent_id,name,description) VALUES(?,?,?)');$stmt->execute([$parent,$name,iq_text($data['description']??null,1000)]);}
iq_json(['ok'=>true,'id'=>(int)$db->lastInsertId()],201);
