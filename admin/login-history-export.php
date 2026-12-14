<?php
require __DIR__ . '/../config.php';

require_role('admin');

$filters = login_history_filters($_GET);
$format = strtolower((string) ($_GET['format'] ?? 'csv'));
if (!in_array($format, ['csv', 'xls'], true)) {
    $format = 'csv';
}

$rows = login_history_fetch($pdo, $filters, 10000);
$stamp = date('Ymd-His');

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="riwayat-login-' . $stamp . '.csv"');
    echo login_history_csv($rows);
    exit;
}

$columns = login_history_export_columns();
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="riwayat-login-' . $stamp . '.xls"');

echo '<html><head><meta charset="UTF-8">'
    . '<style>'
    . 'table{border-collapse:collapse;font-family:Segoe UI,Arial,sans-serif;font-size:12px;}'
    . 'th{background:#f5f1ea;border:1px solid #d6cec1;padding:7px 9px;text-align:left;}'
    . 'td{border:1px solid #e7e0d5;padding:6px 9px;vertical-align:top;}'
    . '.danger{background:#fef2f2;}'
    . '</style></head><body><table><thead><tr>';
foreach ($columns as $column) {
    echo '<th>' . e($column) . '</th>';
}
echo '</tr></thead><tbody>';

foreach ($rows as $row) {
    $values = login_history_export_row($row);
    echo '<tr' . ((int) $row['is_suspicious'] === 1 ? ' class="danger"' : '') . '>';
    foreach ($values as $value) {
        echo '<td>' . e((string) $value) . '</td>';
    }
    echo '</tr>';
}

echo '</tbody></table></body></html>';
exit;
