<?php
declare(strict_types=1);

/**
 * Inventory-IQ database connection.
 * Prefer an explicit INVENTORY_IQ_DATA_DIR. On this cPanel deployment,
 * use the pre-created private directory outside the document root. The
 * in-app storage directory remains the portable fallback.
 */
function inventory_iq_database(): PDO
{
    global $inventoryIqPdo;
    if ($inventoryIqPdo instanceof PDO) {
        return $inventoryIqPdo;
    }

    $dataDirectory = inventory_iq_data_directory();

    $databasePath = rtrim($dataDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'inventory-iq.sqlite';
    $inventoryIqPdo = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $inventoryIqPdo->exec('PRAGMA foreign_keys = ON');
    $inventoryIqPdo->exec('PRAGMA journal_mode = WAL');
    $inventoryIqPdo->exec('PRAGMA busy_timeout = 5000');

    $schemaPath = dirname(__DIR__) . '/database/schema.sql';
    if (!is_file($schemaPath)) {
        throw new RuntimeException('Inventory-IQ database schema is missing.');
    }
    $schema = file_get_contents($schemaPath);
    if ($schema === false) {
        throw new RuntimeException('Unable to read the Inventory-IQ database schema.');
    }
    $inventoryIqPdo->exec($schema);

    return $inventoryIqPdo;
}

/** Resolve and prepare the private application data directory consistently. */
function inventory_iq_data_directory(): string
{
    $configuredDirectory = getenv('INVENTORY_IQ_DATA_DIR');
    $privateDirectory = '/home/bicheveb/inventory-iq-data';

    if (is_string($configuredDirectory) && trim($configuredDirectory) !== '') {
        $dataDirectory = trim($configuredDirectory);
    } elseif (is_dir($privateDirectory)) {
        $dataDirectory = $privateDirectory;
    } else {
        $dataDirectory = dirname(__DIR__) . '/storage';
    }

    if (!is_dir($dataDirectory) && !mkdir($dataDirectory, 0770, true) && !is_dir($dataDirectory)) {
        throw new RuntimeException('Unable to create the Inventory-IQ data directory.');
    }
    if (!is_writable($dataDirectory)) {
        throw new RuntimeException('The Inventory-IQ data directory is not writable by PHP. Check its cPanel permissions.');
    }

    return rtrim($dataDirectory, DIRECTORY_SEPARATOR);
}

/** Close the shared connection before replacing the SQLite database file. */
function inventory_iq_disconnect_database(): void
{
    global $inventoryIqPdo;
    if ($inventoryIqPdo instanceof PDO) {
        $inventoryIqPdo = null;
    }
}
