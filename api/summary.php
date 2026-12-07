<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$db=inventory_iq_database();iq_require_user();
$items=$db->query("SELECT COUNT(*) AS item_count,COALESCE(SUM(quantity),0) AS quantity,
COALESCE(SUM(CASE WHEN estimated_value_minor IS NOT NULL THEN estimated_value_minor*quantity ELSE 0 END),0) AS value_minor,
COUNT(DISTINCT location_id) AS location_count FROM items WHERE archived_at IS NULL")->fetch();
$docs=(int)$db->query('SELECT COUNT(*) FROM item_documents')->fetchColumn();
$photos=(int)$db->query('SELECT COUNT(*) FROM item_photos')->fetchColumn();
iq_json(['summary'=>['items'=>(int)$items['item_count'],'quantity'=>(float)$items['quantity'],'value_minor'=>(int)$items['value_minor'],'locations'=>(int)$items['location_count'],'documents'=>$docs,'photos'=>$photos]]);
