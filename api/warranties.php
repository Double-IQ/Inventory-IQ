<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    iq_json(['error' => 'Method not allowed.'], 405);
}

$rows = $db->query("SELECT i.id, i.uuid, i.name, i.brand, i.model, i.serial_number,
    i.warranty_until, i.purchase_date, i.purchase_price_minor, i.purchase_currency,
    i.estimated_value_minor, i.value_currency, i.quantity, i.condition_label,
    i.description, i.category_id, i.folder_id, i.location_id,
    c.name AS category_name, f.name AS folder_name, l.name AS location_name,
    CAST(julianday(i.warranty_until) - julianday(date('now')) AS INTEGER) AS days_remaining
    FROM items i
    LEFT JOIN categories c ON c.id=i.category_id
    LEFT JOIN folders f ON f.id=i.folder_id
    LEFT JOIN locations l ON l.id=i.location_id
    WHERE i.archived_at IS NULL
      AND i.warranty_until IS NOT NULL
      AND date(i.warranty_until) IS NOT NULL
    ORDER BY date(i.warranty_until) ASC, i.name COLLATE NOCASE ASC
    LIMIT 2000")->fetchAll();

$summary = ['active' => 0, 'expiring' => 0, 'expired' => 0];
foreach ($rows as &$row) {
    $days = (int)$row['days_remaining'];
    if ($days < 0) {
        $row['warranty_status'] = 'expired';
        $summary['expired']++;
    } elseif ($days <= 30) {
        $row['warranty_status'] = 'expiring';
        $summary['expiring']++;
    } else {
        $row['warranty_status'] = 'active';
        $summary['active']++;
    }
}
unset($row);

iq_json(['warranties' => $rows, 'summary' => $summary, 'total' => count($rows)]);
