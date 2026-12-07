<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') iq_json(['error' => 'Method not allowed.'], 405);
iq_require_csrf();

if (!class_exists(PharData::class)) iq_json(['error' => 'This PHP host does not provide PharData, which is required to restore a backup.'], 503);
if (!isset($_FILES['backup']) || !is_array($_FILES['backup'])) iq_json(['error' => 'Choose an Inventory-IQ TAR backup first.'], 422);
$file = $_FILES['backup'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
    iq_json(['error' => 'The backup upload did not complete.'], 422);
}
$archiveBytes = (int)($file['size'] ?? 0);
if ($archiveBytes < 1 || $archiveBytes > 1024 * 1024 * 1024) iq_json(['error' => 'The backup must be larger than zero and no larger than 1 GB.'], 422);

$dataDirectory = rtrim(getenv('INVENTORY_IQ_DATA_DIR') ?: dirname(__DIR__) . '/storage', DIRECTORY_SEPARATOR);
$databasePath = $dataDirectory . DIRECTORY_SEPARATOR . 'inventory-iq.sqlite';
$uploadsPath = $dataDirectory . DIRECTORY_SEPARATOR . 'uploads';
$workspace = $dataDirectory . DIRECTORY_SEPARATOR . '.restore-' . bin2hex(random_bytes(10));
$stageDatabase = $workspace . DIRECTORY_SEPARATOR . 'new.sqlite';
$stageUploads = $workspace . DIRECTORY_SEPARATOR . 'new-uploads';
$oldDatabase = $workspace . DIRECTORY_SEPARATOR . 'old.sqlite';
$oldUploads = $workspace . DIRECTORY_SEPARATOR . 'old-uploads';
$archiveCopy = $workspace . DIRECTORY_SEPARATOR . 'uploaded-backup.tar';
$sidecars = [
    $databasePath . '-wal' => $workspace . DIRECTORY_SEPARATOR . 'old.sqlite-wal',
    $databasePath . '-shm' => $workspace . DIRECTORY_SEPARATOR . 'old.sqlite-shm',
];
$oldDatabaseMoved = false;
$oldUploadsMoved = false;
$newDatabaseInstalled = false;
$newUploadsInstalled = false;

if (!is_dir($dataDirectory) || !is_writable($dataDirectory) || !mkdir($workspace, 0700)) {
    iq_json(['error' => 'The data directory must be writable to stage and safely restore a backup.'], 500);
}

try {
    if (!copy((string)$file['tmp_name'], $archiveCopy)) throw new RuntimeException('Unable to stage the uploaded backup archive.');
    $archive = new PharData($archiveCopy);
    $manifest = null;
    $allowedFiles = [];
    $totalExpanded = 0;
    $entryCount = 0;
    $iterator = new RecursiveIteratorIterator($archive, RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($iterator as $entry) {
        $path = str_replace('\\', '/', $entry->getPathName());
        $marker = '.tar/';
        $position = strpos($path, $marker);
        $name = $position === false ? (string)$entry->getFilename() : substr($path, $position + strlen($marker));
        if ($entry->isDir()) continue;
        $entryCount++;
        $totalExpanded += (int)$entry->getSize();
        if ($entryCount > 20000 || $totalExpanded > 2 * 1024 * 1024 * 1024) throw new RuntimeException('The archive exceeds the allowed number or expanded size of files.');
        $segments = explode('/', $name);
        if ($entry->isLink() || str_contains($name, "\0") || str_starts_with($name, '/') ||
            preg_match('/^[A-Za-z]:/', $name) ||
            in_array('.', $segments, true) || in_array('..', $segments, true) ||
            str_contains($name, '//')) {
            throw new RuntimeException('The archive contains an unsafe file path.');
        }
        if ($name === 'backup-manifest.json') {
            if ($manifest !== null) throw new RuntimeException('The archive contains duplicate manifest files.');
            $manifest = json_decode($entry->getContent(), true);
        } elseif ($name === 'database/inventory-iq.sqlite') {
            if (isset($allowedFiles[$name])) throw new RuntimeException('The archive contains duplicate database files.');
            $allowedFiles[$name] = $entry;
        } elseif (preg_match('#^uploads/(photos/[a-f0-9]{32}\\.(jpg|png|webp|gif)|documents/[a-f0-9]{32}\\.(pdf|jpg|png|webp|txt|docx|xlsx))$#', $name)) {
            if (isset($allowedFiles[$name])) throw new RuntimeException('The archive contains duplicate upload files.');
            $allowedFiles[$name] = $entry;
        } else {
            throw new RuntimeException('The archive contains an unexpected file: ' . $name);
        }
    }

    if (!is_array($manifest) || ($manifest['application'] ?? '') !== 'Inventory-IQ' || (int)($manifest['format_version'] ?? 0) !== 1) {
        throw new RuntimeException('This is not a supported Inventory-IQ backup archive.');
    }
    if (!isset($allowedFiles['database/inventory-iq.sqlite'])) throw new RuntimeException('The backup does not contain the inventory database.');

    if (!mkdir($stageUploads . DIRECTORY_SEPARATOR . 'photos', 0770, true) ||
        !mkdir($stageUploads . DIRECTORY_SEPARATOR . 'documents', 0770, true)) {
        throw new RuntimeException('Unable to prepare the restored upload folders.');
    }
    foreach ($allowedFiles as $name => $entry) {
        $destination = $name === 'database/inventory-iq.sqlite'
            ? $stageDatabase
            : $stageUploads . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, substr($name, strlen('uploads/')));
        $parent = dirname($destination);
        if (!is_dir($parent) && !mkdir($parent, 0770, true)) throw new RuntimeException('Unable to prepare a restored file folder.');
        $sourceStream = @fopen($entry->getPathName(), 'rb');
        $targetStream = @fopen($destination, 'wb');
        if ($sourceStream === false || $targetStream === false) {
            if (is_resource($sourceStream)) fclose($sourceStream);
            if (is_resource($targetStream)) fclose($targetStream);
            throw new RuntimeException('Unable to open a staged backup file.');
        }
        $copiedBytes = stream_copy_to_stream($sourceStream, $targetStream);
        fclose($sourceStream);
        fclose($targetStream);
        if ($copiedBytes === false || $copiedBytes !== (int)$entry->getSize()) {
            throw new RuntimeException('A backup file could not be extracted completely.');
        }
    }

    $checkDb = new PDO('sqlite:' . $stageDatabase, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $checkDb->exec('PRAGMA foreign_keys = ON');
    if ($checkDb->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') throw new RuntimeException('The backup database failed SQLite integrity validation.');
    if ($checkDb->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('The backup database contains broken record relationships.');
    $requiredTables = ['users','items','categories','folders','locations','item_photos','item_documents','item_valuations','item_events','item_service_records','login_attempts'];
    $presentTables = $checkDb->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($requiredTables as $table) if (!in_array($table, $presentTables, true)) throw new RuntimeException('The backup database is missing required Inventory-IQ data.');
    if ((int)$checkDb->query('SELECT COUNT(*) FROM users')->fetchColumn() < 1) throw new RuntimeException('The backup database does not contain an account.');

    foreach ($checkDb->query('SELECT stored_name FROM item_photos')->fetchAll(PDO::FETCH_COLUMN) as $stored) {
        if (!preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp|gif)$/', (string)$stored) ||
            !is_file($stageUploads . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR . $stored)) {
            throw new RuntimeException('A photograph referenced by the database is missing from the backup.');
        }
    }
    foreach ($checkDb->query('SELECT stored_name FROM item_documents')->fetchAll(PDO::FETCH_COLUMN) as $stored) {
        if (!preg_match('/^[a-f0-9]{32}\\.(pdf|jpg|png|webp|txt|docx|xlsx)$/', (string)$stored) ||
            !is_file($stageUploads . DIRECTORY_SEPARATOR . 'documents' . DIRECTORY_SEPARATOR . $stored)) {
            throw new RuntimeException('A document referenced by the database is missing from the backup.');
        }
    }
    $checkDb = null;

    $db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    inventory_iq_disconnect_database();
    $db = null;

    if (is_file($databasePath)) {
        if (!rename($databasePath, $oldDatabase)) throw new RuntimeException('Could not safely move the current database aside.');
        $oldDatabaseMoved = true;
    }
    foreach ($sidecars as $source => $destination) {
        if (is_file($source) && !rename($source, $destination)) throw new RuntimeException('Could not safely move the current SQLite journal files.');
    }
    if (is_dir($uploadsPath)) {
        if (!rename($uploadsPath, $oldUploads)) throw new RuntimeException('Could not safely move the current uploads aside.');
        $oldUploadsMoved = true;
    }
    if (!rename($stageDatabase, $databasePath)) throw new RuntimeException('Could not install the restored database.');
    $newDatabaseInstalled = true;
    if (!rename($stageUploads, $uploadsPath)) throw new RuntimeException('Could not install the restored photographs and documents.');
    $newUploadsInstalled = true;

    $verify = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $verify->exec('PRAGMA foreign_keys = ON');
    if ($verify->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $verify->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('The restored database failed its final integrity check.');
    }
    $verify = null;

    $removeTree = static function (string $path) use (&$removeTree): void {
        if (!is_dir($path)) { if (is_file($path)) @unlink($path); return; }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $child) $child->isDir() ? @rmdir($child->getPathname()) : @unlink($child->getPathname());
        @rmdir($path);
    };
    $removeTree($workspace);
    // The restored backup may contain a different owner account. Invalidate the
    // pre-restore session so the browser must authenticate against restored data.
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    iq_json(['ok' => true, 'message' => 'Inventory-IQ was restored successfully. Please sign in again to use the restored inventory.']);
} catch (Throwable $error) {
    $rollbackOk = true;
    if ($newUploadsInstalled && is_dir($uploadsPath) && !@rename($uploadsPath, $workspace . DIRECTORY_SEPARATOR . 'failed-uploads')) $rollbackOk = false;
    if ($newDatabaseInstalled && is_file($databasePath) && !@unlink($databasePath)) $rollbackOk = false;
    if ($oldDatabaseMoved && is_file($oldDatabase) && !@rename($oldDatabase, $databasePath)) $rollbackOk = false;
    if ($oldUploadsMoved && is_dir($oldUploads) && !@rename($oldUploads, $uploadsPath)) $rollbackOk = false;
    foreach ($sidecars as $source => $destination) {
        if (is_file($destination) && !@rename($destination, $source)) $rollbackOk = false;
    }
    if ($rollbackOk) {
        $removeTree = static function (string $path): void {
            if (!is_dir($path)) { if (is_file($path)) @unlink($path); return; }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $child) $child->isDir() ? @rmdir($child->getPathname()) : @unlink($child->getPathname());
            @rmdir($path);
        };
        $removeTree($workspace);
        $message = 'Restore was stopped and the previous data was restored. ' . $error->getMessage();
    } else {
        $message = 'Restore encountered an error and automatic rollback was incomplete. Do not delete the protected restore workspace: ' . $workspace . '. Contact your hosting administrator before further changes.';
    }
    if (!headers_sent()) iq_json(['error' => $message], 422);
}
