<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$storageWritable = false;
try {
    $dataDirectory = inventory_iq_data_directory();
    $storageWritable = is_dir($dataDirectory) && is_writable($dataDirectory);
} catch (Throwable) {
    $storageWritable = false;
}

$sqliteAvailable = in_array('sqlite', PDO::getAvailableDrivers(), true);
$healthy = $sqliteAvailable && $storageWritable;

http_response_code($healthy ? 200 : 503);
echo json_encode([
    'application' => 'Inventory-IQ',
    'edition' => 'personal',
    'status' => $healthy ? 'ok' : 'needs_configuration',
    'php' => PHP_VERSION,
    'sqlite_driver' => $sqliteAvailable,
    'private_storage_writable' => $storageWritable,
    'timestamp' => gmdate(DATE_ATOM),
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
