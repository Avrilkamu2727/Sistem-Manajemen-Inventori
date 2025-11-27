<?php
require_once __DIR__ . '/auth.php';
require_login();

$type = $_GET['type'] ?? '';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="export_'.$type.'_'.$from.'_to_'.$to.'.csv"');

$out = fopen('php://output', 'w');
fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

if ($type === 'movements_csv') {
    fputcsv($out, ['Datetime','Type','SKU','Item Name','Qty','Ref','Notes']);
    $rows = query('SELECT m.*, i.sku, i.name item_name FROM item_movements m LEFT JOIN items i ON i.id=m.item_id WHERE DATE(m.moved_at) BETWEEN ? AND ? ORDER BY m.moved_at', [$from, $to])->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [$r['moved_at'], $r['type'], $r['sku'], $r['item_name'], (int)$r['qty'], $r['ref_no'], $r['notes']]);
    }
} elseif ($type === 'payments_csv') {
    fputcsv($out, ['Datetime','Invoice','Customer','Amount','Status','Method']);
    $rows = query('SELECT p.*, c.name customer FROM payments p LEFT JOIN customers c ON c.id=p.customer_id WHERE DATE(COALESCE(p.paid_at, NOW())) BETWEEN ? AND ? ORDER BY COALESCE(p.paid_at, p.id)', [$from, $to])->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, [$r['paid_at'], $r['invoice_no'], $r['customer'], (float)$r['amount'], $r['status'], $r['method']]);
    }
} else {
    fputcsv($out, ['Unknown export type']);
}

fclose($out);
exit;
?>

