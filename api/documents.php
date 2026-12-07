<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db=inventory_iq_database();
iq_require_user();
$dataDirectory=getenv('INVENTORY_IQ_DATA_DIR')?:dirname(__DIR__).'/storage';
$uploadsDirectory=rtrim($dataDirectory,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'uploads';
$documentDirectory=$uploadsDirectory.DIRECTORY_SEPARATOR.'documents';
if(is_link($uploadsDirectory)||is_link($documentDirectory))iq_json(['error'=>'Document storage must not use symbolic-link directories.'],500);
$maxBytes=15*1024*1024;
$method=$_SERVER['REQUEST_METHOD']??'GET';

if($method==='GET'&&isset($_GET['document'])){
    $documentId=filter_var($_GET['document'],FILTER_VALIDATE_INT);
    if(!$documentId||$documentId<1){http_response_code(404);exit;}
    $stmt=$db->prepare('SELECT d.stored_name,d.original_name,d.mime_type FROM item_documents d JOIN items i ON i.id=d.item_id WHERE d.id=? AND i.archived_at IS NULL');
    $stmt->execute([$documentId]);$doc=$stmt->fetch();
    if(!$doc||!preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png|webp|txt|docx|xlsx)$/',(string)$doc['stored_name'])){http_response_code(404);exit;}
    $path=$documentDirectory.DIRECTORY_SEPARATOR.$doc['stored_name'];
    if(!is_file($path)||is_link($path)){http_response_code(404);exit;}
    $finfo=new finfo(FILEINFO_MIME_TYPE);$actual=$finfo->file($path);
    if($actual!==$doc['mime_type']){http_response_code(404);exit;}
    $name=str_replace(["\r","\n",'"','\\'],['','','_','_'],(string)$doc['original_name']);
    header('Content-Type: '.$doc['mime_type']);header('Content-Length: '.(string)filesize($path));
    header('Content-Disposition: attachment; filename="'.$name.'"');header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');readfile($path);exit;
}

if($method==='GET'){
    $itemId=filter_var($_GET['item_id']??0,FILTER_VALIDATE_INT);
    if(isset($_GET['item_id'])&&(!$itemId||$itemId<1))iq_json(['error'=>'A valid item ID is required.'],400);
    if($itemId){$check=$db->prepare('SELECT id FROM items WHERE id=? AND archived_at IS NULL');$check->execute([$itemId]);if(!$check->fetchColumn())iq_json(['error'=>'Item not found.'],404);}
    $sql='SELECT d.id,d.item_id,d.document_type,d.original_name,d.mime_type,d.file_size,d.created_at,i.name AS item_name FROM item_documents d JOIN items i ON i.id=d.item_id WHERE i.archived_at IS NULL';
    $params=[];if($itemId){$sql.=' AND d.item_id=?';$params[]=$itemId;}$sql.=' ORDER BY d.created_at DESC,d.id DESC LIMIT 500';
    $stmt=$db->prepare($sql);$stmt->execute($params);$documents=array_map(static fn(array $d):array=>$d+['url'=>'/api/documents.php?document='.(int)$d['id']],$stmt->fetchAll());
    iq_json(['documents'=>$documents]);
}

if(!in_array($method,['POST','DELETE'],true))iq_json(['error'=>'Method not allowed.'],405);
iq_require_csrf();
$itemId=filter_var($_GET['item_id']??0,FILTER_VALIDATE_INT);
if(!$itemId||$itemId<1)iq_json(['error'=>'A valid item ID is required.'],400);
$item=$db->prepare('SELECT id FROM items WHERE id=? AND archived_at IS NULL');$item->execute([$itemId]);
if(!$item->fetchColumn())iq_json(['error'=>'Item not found.'],404);

if($method==='POST'){
    if(!isset($_FILES['document'])||!is_array($_FILES['document']))iq_json(['error'=>'Choose a document to upload.'],422);
    $file=$_FILES['document'];
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)iq_json(['error'=>'The document upload did not complete.'],422);
    $size=(int)($file['size']??0);if($size<1||$size>$maxBytes)iq_json(['error'=>'Each document must be smaller than 15 MB.'],422);
    if(!is_uploaded_file((string)$file['tmp_name']))iq_json(['error'=>'Invalid upload.'],422);
    $original=basename(str_replace('\\','/',(string)($file['name']??'document')));
    $original=preg_replace('/[\x00-\x1F\x7F]/u','',$original)??'document';
    if($original===''||strlen($original)>180)$original=substr($original,0,180);
    $extension=strtolower(pathinfo($original,PATHINFO_EXTENSION));
    $finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file((string)$file['tmp_name']);
    $allowed=[
      'application/pdf'=>['pdf','pdf'],
      'image/jpeg'=>['jpg','jpg'],'image/png'=>['png','png'],'image/webp'=>['webp','webp'],
      'text/plain'=>['txt','txt'],
      'application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>['docx','docx'],
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>['xlsx','xlsx']
    ];
    if(!isset($allowed[$mime])||!($extension===$allowed[$mime][0]||($mime==='image/jpeg'&&$extension==='jpeg')))iq_json(['error'=>'Supported files: PDF, JPG, PNG, WebP, TXT, DOCX and XLSX. The file type and extension must match.'],422);
    if(!is_dir($documentDirectory)&&!mkdir($documentDirectory,0770,true)&&!is_dir($documentDirectory))iq_json(['error'=>'Private document storage is unavailable.'],500);
    $stored=bin2hex(random_bytes(16)).'.'.$allowed[$mime][1];$destination=$documentDirectory.DIRECTORY_SEPARATOR.$stored;
    if(!move_uploaded_file((string)$file['tmp_name'],$destination))iq_json(['error'=>'Could not save the uploaded document.'],500);
    $db->beginTransaction();
    try{
        $type=(string)($_POST['document_type']??'other');
        $types=['receipt','manual','invoice','certificate','insurance','other'];if(!in_array($type,$types,true))$type='other';
        $stmt=$db->prepare('INSERT INTO item_documents(item_id,document_type,original_name,stored_name,mime_type,file_size) VALUES(?,?,?,?,?,?)');
        $stmt->execute([$itemId,$type,$original,$stored,$mime,$size]);$id=(int)$db->lastInsertId();
        $db->prepare('UPDATE items SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$itemId]);
        $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$itemId,'document_added','Document attached: '.$original]);
        $db->commit();
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();@unlink($destination);throw $error;}
    iq_json(['ok'=>true,'id'=>$id],201);
}

$documentId=filter_var($_GET['id']??0,FILTER_VALIDATE_INT);if(!$documentId||$documentId<1)iq_json(['error'=>'A valid document ID is required.'],400);
$stmt=$db->prepare('SELECT stored_name,original_name FROM item_documents WHERE id=? AND item_id=?');$stmt->execute([$documentId,$itemId]);$doc=$stmt->fetch();
if(!$doc)iq_json(['error'=>'Document not found.'],404);
$db->beginTransaction();
try{
    $db->prepare('DELETE FROM item_documents WHERE id=? AND item_id=?')->execute([$documentId,$itemId]);
    $db->prepare('UPDATE items SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$itemId]);
    $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$itemId,'document_removed','Document removed: '.$doc['original_name']]);
    $db->commit();
}catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
if(preg_match('/^[a-f0-9]{32}\\.(pdf|jpg|png|webp|txt|docx|xlsx)$/',(string)$doc['stored_name']))@unlink($documentDirectory.DIRECTORY_SEPARATOR.$doc['stored_name']);
iq_json(['ok'=>true]);
