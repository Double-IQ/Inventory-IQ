<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
http_response_code(200);
echo json_encode([
    'application' => 'Inventory-IQ',
    'edition' => 'personal',
    'status' => 'ok',
    'php' => PHP_VERSION,
    'sqlite_driver' => in_array('sqlite', PDO::getAvailableDrivers(), true),
    'timestamp' => gmdate(DATE_ATOM),
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
