<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    iq_json(['error' => 'Method not allowed.'], 405);
}

if (!class_exists(PharData::class)) {
    iq_json(['error' => 'This PHP host does not provide PharData, which is required to create a backup archive.'], 503);
}

$dataDirectory = getenv('INVENTORY_IQ_DATA_DIR') ?: dirname(__DIR__) . '/storage';
$dataDirectory = rtrim($dataDirectory, DIRECTORY_SEPARATOR);
$databasePath = $dataDirectory . DIRECTORY_SEPARATOR . 'inventory-iq.sqlite';
if (!is_file($databasePath) || !is_readable($databasePath)) {
    iq_json(['error' => 'The inventory database could not be found.'], 500);
}

$workDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inventory-iq-backup-' . bin2hex(random_bytes(8));
if (!mkdir($workDirectory, 0700, true)) {
    iq_json(['error' => 'Unable to prepare a temporary backup workspace.'], 500);
}
$archivePath = $workDirectory . DIRECTORY_SEPARATOR . 'inventory-iq-backup.tar';
$snapshotPath = $workDirectory . DIRECTORY_SEPARATOR . 'inventory-iq.sqlite';

try {
    // VACUUM INTO creates a consistent SQLite snapshot, including committed WAL data.
    $quotedSnapshot = "'" . str_replace("'", "''", $snapshotPath) . "'";
    $db->exec('VACUUM INTO ' . $quotedSnapshot);

    $archive = new PharData($archivePath);
    $archive->addFile($snapshotPath, 'database/inventory-iq.sqlite');

    $uploadsRoot = $dataDirectory . DIRECTORY_SEPARATOR . 'uploads';
    if (is_dir($uploadsRoot)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $absolute = $file->getPathname();
            $relative = substr($absolute, strlen($uploadsRoot) + 1);
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            if (!preg_match('#^(photos|documents)/[a-f0-9]{32}\\.(jpg|png|webp|gif|pdf|txt|docx|xlsx)$#', $relative)) {
                continue;
            }
            $archive->addFile($absolute, 'uploads/' . $relative);
        }
    }

    $metadata = [
        'application' => 'Inventory-IQ',
        'format_version' => 1,
        'created_at' => gmdate('c'),
        'contents' => ['database/inventory-iq.sqlite', 'uploads/photos/', 'uploads/documents/'],
    ];
    $archive->addFromString('backup-manifest.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    if (!is_file($archivePath) || filesize($archivePath) < 1) {
        throw new RuntimeException('The backup archive was not created.');
    }

    $filename = 'inventory-iq-backup-' . gmdate('Y-m-d-His') . '.tar';
    header('Content-Type: application/x-tar');
    header('Content-Length: ' . (string)filesize($archivePath));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    readfile($archivePath);
} catch (Throwable $error) {
    if (!headers_sent()) {
        iq_json(['error' => 'Backup could not be completed. Check that the data directory is readable and writable and that PHP has sufficient memory and execution time.'], 500);
    }
} finally {
    unset($archive);
    foreach (glob($workDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
        if (is_file($path)) @unlink($path);
    }
    @rmdir($workDirectory);
}
exit;
