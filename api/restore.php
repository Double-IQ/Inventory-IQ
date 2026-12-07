<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    iq_json(['error' => 'Method not allowed.'], 405);
}
iq_require_csrf();

if (!class_exists(PharData::class)) {
    iq_json(['error' => 'This PHP host does not provide PharData, which is required to restore a backup.'], 503);
}
if (!isset($_FILES['backup']) || !is_array($_FILES['backup'])) {
    iq_json(['error' => 'Choose an Inventory-IQ TAR backup first.'], 422);
}
$file = $_FILES['backup'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
    iq_json(['error' => 'The backup upload did not complete.'], 422);
}
$archiveBytes = (int)($file['size'] ?? 0);
if ($archiveBytes < 1 || $archiveBytes > 1024 * 1024 * 1024) {
    iq_json(['error' => 'The backup must be larger than zero and no larger than 1 GB.'], 422);
}

$dataDirectory = rtrim(getenv('INVENTORY_IQ_DATA_DIR') ?: dirname(__DIR__) . '/storage', DIRECTORY_SEPARATOR);
$databasePath = $dataDirectory . DIRECTORY_SEPARATOR . 'inventory-iq.sqlite';
$uploadsPath = $dataDirectory . DIRECTORY_SEPARATOR . 'uploads';
$workspace = $dataDirectory . DIRECTORY_SEPARATOR . '.restore-' . bin2hex(random_bytes(10));
$stageDatabase = $workspace . DIRECTORY_SEPARATOR . 'new.sqlite';
$stageUploads = $workspace . DIRECTORY_SEPARATOR . 'new-uploads';
$oldDatabase = $workspace . DIRECTORY_SEPARATOR . 'old.sqlite';
$oldUploads = $workspace . DIRECTORY_SEPARATOR . 'old-uploads';
$sidecars = [
    $databasePath . '-wal' => $workspace . DIRECTORY_SEPARATOR . 'old.sqlite-wal',
    $databasePath . '-shm' => $workspace . DIRECTORY_SEPARATOR . 'old.sqlite-shm',
];
$swappedDatabase = false;
$swappedUploads = false;
$oldDatabaseMoved = false;
$oldUploadsMoved = false;

if (!is_dir($dataDirectory) || !is_writable($dataDirectory) || !mkdir($workspace, 0700)) {
    iq_json(['error' => 'The data directory must be writable to stage and safely restore a backup.'], 500);
}

try {
    $archive = new PharData((string)$file['tmp_name']);
    $manifest = null;
    $totalExpanded = 0;
    $entryCount = 0;
    $allowedFiles = [];
    foreach ($archive as $name => $entry) {
        $name = str_replace('\\', '/', (string)$name);
        if ($entry->isDir()) {
            continue;
        }
        $entryCount++;
        $totalExpanded += (int)$entry->getSize();
        if ($entryCount > 20000 || $totalExpanded > 2 * 1024 * 1024 * 1024) {
            throw new RuntimeException('The archive exceeds the allowed number or expanded size of files.');
        }
        if ($entry->isLink() || str_contains($name, '../') || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
            throw new RuntimeException('The archive contains an unsafe file path.');
        }
        if ($name === 'backup-manifest.json') {
            $manifest = json_decode($entry->getContent(), true);
            continue;
        }
        if ($name === 'database/inventory-iq.sqlite') {
            $allowedFiles[$name] = $entry;
            continue;
        }
        if (preg_match('#^uploads/(photos/[a-f0-9]{32}\\.(jpg|png|webp|gif)|documents/[a-f0-9]{32}\\.(pdf|jpg|png|webp|txt|docx|xlsx))$#', $name)) {
            $allowedFiles[$name] = $entry;
            continue;
        }
        throw new RuntimeException('The archive contains an unexpected file: ' . $name);
    }

    if (!is_array($manifest) || ($manifest['application'] ?? '') !== 'Inventory-IQ' || (int)($manifest['format_version'] ?? 0) !== 1) {
        throw new RuntimeException('This is not a supported Inventory-IQ backup archive.');
    }
    if (!isset($allowedFiles['database/inventory-iq.sqlite'])) {
        throw new RuntimeException('The backup does not contain the inventory database.');
    }
    if (!mkdir($stageUploads . DIRECTORY_SEPARATOR . 'photos', 0770, true) ||
        !mkdir($stageUploads . DIRECTORY_SEPARATOR . 'documents', 0770, true)) {
        throw new RuntimeException('Unable to prepare the restored upload folders.');
    }

    foreach ($allowedFiles as $name => $entry) {
        $relative = substr($name, strlen('uploads/'));
        if ($name === 'database/inventory-iq.sqlite') {
            $destination = $stageDatabase;
        } else {
            $destination = $stageUploads . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        }
        $parent = dirname($destination);
        if (!is_dir($parent) && !mkdir($parent, 0770, true)) {
            throw new RuntimeException('Unable to prepare a restored file folder.');
        }
        $bytes = $entry->getContent();
        if (file_put_contents($destination, $bytes, LOCK_EX) === false) {
            throw new RuntimeException('Unable to extract a backup file.');
        }
    }

    $checkDb = new PDO('sqlite:' . $stageDatabase, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $checkDb->exec('PRAGMA foreign_keys = ON');
    if ($checkDb->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('The backup database failed SQLite integrity validation.');
    }
    if ($checkDb->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('The backup database contains broken record relationships.');
    }
    $requiredTables = ['users','items','categories','folders','locations','item_photos','item_documents','item_valuations','item_events'];
    $tableQuery = $checkDb->query("SELECT name FROM sqlite_master WHERE type='table'");
    $presentTables = $tableQuery->fetchAll(PDO::FETCH_COLUMN);
    foreach ($requiredTables as $table) {
        if (!in_array($table, $presentTables, true)) {
            throw new RuntimeException('The backup database is missing required Inventory-IQ data.');
        }
    }
    if ((int)$checkDb->query('SELECT COUNT(*) FROM users')->fetchColumn() < 1) {
        throw new RuntimeException('The backup database does not contain an account.');
    }

    $photoNames = $checkDb->query('SELECT stored_name FROM item_photos')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($photoNames as $stored) {
        if (!preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp|gif)$/', (string)$stored) ||
            !is_file($stageUploads . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR . $stored)) {
            throw new RuntimeException('A photograph referenced by the database is missing from the backup.');
        }
    }
    $documentNames = $checkDb->query('SELECT stored_name FROM item_documents')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($documentNames as $stored) {
        if (!preg_match('/^[a-f0-9]{32}\\.(pdf|jpg|png|webp|txt|docx|xlsx)$/', (string)$stored) ||
            !is_file($stageUploads . DIRECTORY_SEPARATOR . 'documents' . DIRECTORY_SEPARATOR . $stored)) {
            throw new RuntimeException('A document referenced by the database is missing from the backup.');
        }
    }
    $checkDb = null;

    // Flush committed WAL pages, then close the shared connection before swapping files.
    $db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    inventory_iq_disconnect_database();
    $db = null;

    if (is_file($databasePath)) {
        if (!rename($databasePath, $oldDatabase)) throw new RuntimeException('Could not safely move the current database aside.');
        $oldDatabaseMoved = true;
    }
    foreach ($sidecars as $source => $destination) {
        if (is_file($source) && !rename($source, $destination)) {
            throw new RuntimeException('Could not safely move the current SQLite journal files.');
        }
    }
    if (is_dir($uploadsPath)) {
        if (!rename($uploadsPath, $oldUploads)) throw new RuntimeException('Could not safely move the current uploads aside.');
        $oldUploadsMoved = true;
    }

    if (!rename($stageDatabase, $databasePath)) throw new RuntimeException('Could not install the restored database.');
    $swappedDatabase = true;
    if (!rename($stageUploads, $uploadsPath)) throw new RuntimeException('Could not install the restored photos and documents.');
    $swappedUploads = true;

    $verify = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $verify->exec('PRAGMA foreign_keys = ON');
    if ($verify->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $verify->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('The restored database failed its final integrity check.');
    }
    $verify = null;

    // The old data is retained in the temporary workspace until all checks pass.
    foreach (glob($workspace . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
        if (is_file($path)) @unlink($path);
        elseif (is_dir($path)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $child) $child->isDir() ? @rmdir($child->getPathname()) : @unlink($child->getPathname());
            @rmdir($path);
        }
    }
    @rmdir($workspace);
    iq_json(['ok' => true, 'message' => 'Inventory-IQ was restored successfully. Reload the app to use the restored inventory.']);
} catch (Throwable $error) {
    // Roll back to the pre-restore files if any part of the swap or final validation fails.
    if ($swappedUploads && is_dir($uploadsPath)) {
        $failedUploads = $workspace . DIRECTORY_SEPARATOR . 'failed-uploads';
        @rename($uploadsPath, $failedUploads);
    }
    if ($swappedDatabase && is_file($databasePath)) {
        @unlink($databasePath);
    }
    if ($oldDatabaseMoved && is_file($oldDatabase)) {
        @rename($oldDatabase, $databasePath);
    }
    if ($oldUploadsMoved && is_dir($oldUploads)) {
        @rename($oldUploads, $uploadsPath);
    }
    foreach ($sidecars as $source => $destination) {
        if (is_file($destination)) @rename($destination, $source);
    }
    if (!headers_sent()) {
        iq_json(['error' => 'Restore was stopped and the previous data was retained. ' . $error->getMessage()], 422);
    }
} finally {
    if (isset($archive)) unset($archive);
}
