<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();

$dataDirectory = getenv('INVENTORY_IQ_DATA_DIR') ?: dirname(__DIR__) . '/storage';
$uploadsDirectory = rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads';
$photoDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . 'photos';
if (is_link($uploadsDirectory) || is_link($photoDirectory)) {
    iq_json(['error' => 'Photo storage must not use symbolic-link directories.'], 500);
}
$maxBytes = 8 * 1024 * 1024;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Serve an image only after checking the signed-in session and its database record.
if ($method === 'GET' && isset($_GET['photo'])) {
    $photoId = filter_var($_GET['photo'], FILTER_VALIDATE_INT);
    if (!$photoId || $photoId < 1) { http_response_code(404); exit; }
    $stmt = $db->prepare('SELECT p.stored_name FROM item_photos p JOIN items i ON i.id=p.item_id WHERE p.id=? AND i.archived_at IS NULL');
    $stmt->execute([$photoId]);
    $stored = $stmt->fetchColumn();
    if (!$stored || !preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp|gif)$/', (string)$stored)) { http_response_code(404); exit; }
    $path = $photoDirectory . DIRECTORY_SEPARATOR . $stored;
    if (!is_file($path) || is_link($path)) { http_response_code(404); exit; }
    $info = @getimagesize($path);
    $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
    if (!$info || !in_array($info['mime'] ?? '', $allowed, true)) { http_response_code(404); exit; }
    header('Content-Type: ' . $info['mime']);
    header('Content-Length: ' . (string)filesize($path));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$itemId = filter_var($_GET['item_id'] ?? 0, FILTER_VALIDATE_INT);
if (!$itemId || $itemId < 1) iq_json(['error' => 'A valid item ID is required.'], 400);
$item = $db->prepare('SELECT id FROM items WHERE id=? AND archived_at IS NULL');
$item->execute([$itemId]);
if (!$item->fetchColumn()) iq_json(['error' => 'Item not found.'], 404);

if ($method === 'GET') {
    $stmt = $db->prepare('SELECT id,caption,sort_order,created_at FROM item_photos WHERE item_id=? ORDER BY sort_order,id');
    $stmt->execute([$itemId]);
    $photos = array_map(static fn(array $p): array => $p + ['url' => '/api/photos.php?photo=' . (int)$p['id']], $stmt->fetchAll());
    iq_json(['photos' => $photos]);
}

if ($method === 'POST') {
    iq_require_csrf();
    if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) iq_json(['error' => 'Choose an image to upload.'], 422);
    $file = $_FILES['photo'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) iq_json(['error' => 'The image upload did not complete.'], 422);
    if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > $maxBytes) iq_json(['error' => 'Each photo must be smaller than 8 MB.'], 422);
    if (!is_uploaded_file((string)$file['tmp_name'])) iq_json(['error' => 'Invalid upload.'], 422);
    $info = @getimagesize((string)$file['tmp_name']);
    $mime = $info['mime'] ?? '';
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    if (!$info || !isset($extensions[$mime])) iq_json(['error' => 'Use a JPEG, PNG, WebP or GIF image.'], 422);
    if (($info[0] ?? 0) > 8000 || ($info[1] ?? 0) > 8000 || ((int)($info[0] ?? 0) * (int)($info[1] ?? 0)) > 32000000) iq_json(['error' => 'The image dimensions are too large.'], 422);
    if (!is_dir($photoDirectory) && !mkdir($photoDirectory, 0770, true) && !is_dir($photoDirectory)) iq_json(['error' => 'Photo storage is unavailable.'], 500);
    $stored = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $photoDirectory . DIRECTORY_SEPARATOR . $stored;
    if (!move_uploaded_file((string)$file['tmp_name'], $destination)) iq_json(['error' => 'Could not save the uploaded image.'], 500);
    $db->beginTransaction();
    try {
        $caption = iq_text($_POST['caption'] ?? null, 160);
        $stmt = $db->prepare('INSERT INTO item_photos(item_id,stored_name,caption,sort_order) VALUES(?,?,?,COALESCE((SELECT MAX(sort_order)+1 FROM item_photos WHERE item_id=?),0))');
        $stmt->execute([$itemId, $stored, $caption, $itemId]);
        $photoId = (int)$db->lastInsertId();
        $db->prepare('UPDATE items SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$itemId]);
        $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$itemId,'photo_added','Photo added to item']);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        @unlink($destination);
        throw $error;
    }
    iq_json(['ok' => true, 'id' => $photoId, 'url' => '/api/photos.php?photo=' . $photoId], 201);
}

if ($method === 'DELETE') {
    iq_require_csrf();
    $photoId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
    if (!$photoId || $photoId < 1) iq_json(['error' => 'A valid photo ID is required.'], 400);
    $stmt = $db->prepare('SELECT stored_name FROM item_photos WHERE id=? AND item_id=?');
    $stmt->execute([$photoId, $itemId]);
    $stored = $stmt->fetchColumn();
    if (!$stored) iq_json(['error' => 'Photo not found.'], 404);
    $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM item_photos WHERE id=? AND item_id=?')->execute([$photoId, $itemId]);
        $db->prepare('INSERT INTO item_events(item_id,event_type,summary) VALUES(?,?,?)')->execute([$itemId,'photo_removed','Photo removed from item']);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    if (preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp|gif)$/', (string)$stored)) @unlink($photoDirectory . DIRECTORY_SEPARATOR . $stored);
    iq_json(['ok' => true]);
}

iq_json(['error' => 'Method not allowed.'], 405);
