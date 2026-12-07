<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$db = inventory_iq_database();
iq_require_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    iq_json(['error'=>'Method not allowed.'],405);
}

$sql = "SELECT i.id,i.uuid,i.name,i.description,i.brand,i.model,i.serial_number,i.barcode,
               i.condition_label,i.quantity,i.purchase_date,i.purchase_price_minor,i.purchase_currency,
               i.estimated_value_minor,i.value_currency,i.warranty_until,i.created_at,i.updated_at,
               c.name AS category_name,f.name AS folder_name,l.name AS location_name,
               (SELECT COUNT(*) FROM item_documents d WHERE d.item_id=i.id) AS document_count,
               (SELECT COUNT(*) FROM item_photos p WHERE p.item_id=i.id) AS photo_count
        FROM items i
        LEFT JOIN categories c ON c.id=i.category_id
        LEFT JOIN folders f ON f.id=i.folder_id
        LEFT JOIN locations l ON l.id=i.location_id
        WHERE i.archived_at IS NULL
        ORDER BY COALESCE(c.name,'Uncategorised'),i.name COLLATE NOCASE";
$items = $db->query($sql)->fetchAll();

$format = strtolower((string)($_GET['format'] ?? 'json'));
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventory-iq-household-inventory.csv"');
    header('Cache-Control: no-store, private');
    $out=fopen('php://output','wb');
    fwrite($out,"\xEF\xBB\xBF");
    $headers=['Item','Brand','Model','Serial number','Barcode','Category','Folder','Location','Condition','Quantity','Purchase date','Purchase price','Purchase currency','Estimated value','Value currency','Warranty until','Documents','Photos','Description'];
    fputcsv($out,$headers);
    foreach($items as $item){
        $row=[$item['name'],$item['brand'],$item['model'],$item['serial_number'],$item['barcode'],$item['category_name'],$item['folder_name'],$item['location_name'],$item['condition_label'],$item['quantity'],$item['purchase_date'],
            $item['purchase_price_minor']===null?'':number_format((int)$item['purchase_price_minor']/100,2,'.',''),$item['purchase_currency'],
            $item['estimated_value_minor']===null?'':number_format((int)$item['estimated_value_minor']/100,2,'.',''),$item['value_currency'],$item['warranty_until'],$item['document_count'],$item['photo_count'],$item['description']];
        $row=array_map(static function($value){$value=(string)($value??'');return preg_match('/^[\s]*[=+@\-]/',$value)?"'".$value:$value;},$row);
        fputcsv($out,$row);
    }
    fclose($out);
    exit;
}

$summary=$db->query("SELECT COUNT(*) AS item_count,COALESCE(SUM(quantity),0) AS total_quantity,
    SUM(CASE WHEN warranty_until IS NOT NULL AND date(warranty_until)>=date('now') THEN 1 ELSE 0 END) AS covered_items,
    SUM(CASE WHEN warranty_until IS NOT NULL AND date(warranty_until)<date('now') THEN 1 ELSE 0 END) AS expired_warranties
    FROM items WHERE archived_at IS NULL")->fetch();

$valuesByCurrency=$db->query("SELECT value_currency AS currency,COALESCE(SUM(estimated_value_minor*quantity),0) AS total_minor
    FROM items WHERE archived_at IS NULL AND estimated_value_minor IS NOT NULL GROUP BY value_currency ORDER BY value_currency")->fetchAll();
$purchaseByCurrency=$db->query("SELECT purchase_currency AS currency,COALESCE(SUM(purchase_price_minor*quantity),0) AS total_minor
    FROM items WHERE archived_at IS NULL AND purchase_price_minor IS NOT NULL GROUP BY purchase_currency ORDER BY purchase_currency")->fetchAll();

$byCategory=$db->query("SELECT COALESCE(c.name,'Uncategorised') AS label,COUNT(i.id) AS item_count,
    COALESCE(SUM(CASE WHEN i.estimated_value_minor IS NOT NULL THEN i.estimated_value_minor*i.quantity ELSE 0 END),0) AS value_minor
    FROM items i LEFT JOIN categories c ON c.id=i.category_id WHERE i.archived_at IS NULL
    GROUP BY c.id,c.name ORDER BY value_minor DESC,label COLLATE NOCASE")->fetchAll();
$byLocation=$db->query("SELECT COALESCE(l.name,'No location') AS label,COUNT(i.id) AS item_count
    FROM items i LEFT JOIN locations l ON l.id=i.location_id WHERE i.archived_at IS NULL
    GROUP BY l.id,l.name ORDER BY item_count DESC,label COLLATE NOCASE")->fetchAll();

iq_json(['generated_at'=>date(DATE_ATOM),'summary'=>$summary,'values_by_currency'=>$valuesByCurrency,'purchase_by_currency'=>$purchaseByCurrency,'by_category'=>$byCategory,'by_location'=>$byLocation,'items'=>$items]);
