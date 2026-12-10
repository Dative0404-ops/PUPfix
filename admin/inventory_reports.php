<?php
/**
 * Inventory reports: complete room, building, category, damaged/broken and
 * missing-item reports with CSV, Excel and print/PDF export.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');

$report   = $_GET['report'] ?? 'room';
if (!in_array($report, ['room', 'building', 'damage', 'missing', 'category'], true)) $report = 'room';
$building = trim($_GET['building'] ?? '');
$roomF    = trim($_GET['room'] ?? '');
$catF     = (int)($_GET['category'] ?? 0);
$export   = $_GET['export'] ?? '';

$labels = [
    'room' => 'Complete room inventory',
    'building' => 'Building inventory summary',
    'damage' => 'Damaged & broken items',
    'missing' => 'Missing items',
    'category' => 'Category inventory summary',
];

$where = ['1=1']; $p = [];
if ($building !== '') { $where[] = 'r.building = ?'; $p[] = $building; }
if ($roomF !== '')    { $where[] = 'r.name LIKE ?';    $p[] = "%$roomF%"; }
if ($catF)            { $where[] = 'i.category_id = ?'; $p[] = $catF; }
$sq = trim($_GET['q'] ?? '');
if ($sq !== '') { $where[] = '(i.item_name LIKE ? OR i.remarks LIKE ? OR i.conducted_by LIKE ?)'; array_push($p, "%$sq%", "%$sq%", "%$sq%"); }
if ($report === 'damage')  $where[] = '(i.damaged_qty > 0 OR i.broken_qty > 0)';
if ($report === 'missing') $where[] = 'i.missing_qty > 0';
$sort = $_GET['sort'] ?? '';
$dir  = strtolower($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$per  = (int)($_GET['per'] ?? 25);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 25;
$w = implode(' AND ', $where);
$base = 'FROM inventory_items i JOIN rooms r ON r.id = i.room_id JOIN inventory_categories c ON c.id = i.category_id WHERE ' . $w;

if ($report === 'room') {
    $headers = ['Building', 'Room', 'Item', 'Category', 'Good', 'Damaged', 'Broken', 'Missing', 'Total', 'Inventory date', 'Conducted by', 'Remarks'];
    $select  = 'SELECT r.building, r.name AS room, i.item_name, c.name AS category, i.good_qty, i.damaged_qty, i.broken_qty, i.missing_qty, i.total_qty, i.inventory_date, i.conducted_by, i.remarks';
    $group   = '';
    $default = 'r.building, r.name, c.sort_order, i.item_name';
    $sorts   = ['building' => 'r.building', 'room' => 'r.name', 'item' => 'i.item_name', 'category' => 'c.name', 'total' => 'i.total_qty', 'date' => 'i.inventory_date'];
} elseif ($report === 'building') {
    $headers = ['Building', 'Rooms', 'Items recorded', 'Total', 'Good', 'Damaged', 'Broken', 'Missing'];
    $select  = 'SELECT r.building, COUNT(DISTINCT r.id) rooms, COUNT(i.id) records, COALESCE(SUM(i.total_qty),0) total, COALESCE(SUM(i.good_qty),0) good, COALESCE(SUM(i.damaged_qty),0) damaged, COALESCE(SUM(i.broken_qty),0) broken, COALESCE(SUM(i.missing_qty),0) missing';
    $group   = 'GROUP BY r.building';
    $default = 'r.building';
    $sorts   = ['building' => 'r.building', 'records' => 'records', 'total' => 'total'];
} elseif ($report === 'damage') {
    $headers = ['Building', 'Room', 'Item', 'Category', 'Total', 'Damaged', 'Broken', 'Inventory date', 'Conducted by', 'Remarks'];
    $select  = 'SELECT r.building, r.name AS room, i.item_name, c.name AS category, i.total_qty, i.damaged_qty, i.broken_qty, i.inventory_date, i.conducted_by, i.remarks';
    $group   = '';
    $default = '(i.broken_qty + i.damaged_qty) DESC, r.building, r.name';
    $sorts   = ['building' => 'r.building', 'room' => 'r.name', 'item' => 'i.item_name', 'category' => 'c.name', 'total' => 'i.total_qty', 'date' => 'i.inventory_date'];
} elseif ($report === 'missing') {
    $headers = ['Building', 'Room', 'Item', 'Category', 'Total', 'Missing', 'Inventory date', 'Conducted by', 'Remarks'];
    $select  = 'SELECT r.building, r.name AS room, i.item_name, c.name AS category, i.total_qty, i.missing_qty, i.inventory_date, i.conducted_by, i.remarks';
    $group   = '';
    $default = 'r.building, r.name, i.item_name';
    $sorts   = ['building' => 'r.building', 'room' => 'r.name', 'item' => 'i.item_name', 'category' => 'c.name', 'date' => 'i.inventory_date'];
} else {
    $headers = ['Category', 'Item types', 'Items recorded', 'Total', 'Good', 'Damaged', 'Broken', 'Missing'];
    $select  = 'SELECT c.name AS category, COUNT(DISTINCT i.item_type_id) types, COUNT(i.id) records, COALESCE(SUM(i.total_qty),0) total, COALESCE(SUM(i.good_qty),0) good, COALESCE(SUM(i.damaged_qty),0) damaged, COALESCE(SUM(i.broken_qty),0) broken, COALESCE(SUM(i.missing_qty),0) missing';
    $group   = 'GROUP BY c.id';
    $default = 'c.sort_order, c.name';
    $sorts   = ['category' => 'c.name', 'records' => 'records', 'total' => 'total'];
}
$sortLabels = ['building' => 'Building', 'room' => 'Room', 'item' => 'Item', 'category' => 'Category', 'total' => 'Total', 'date' => 'Inventory date', 'records' => 'Items recorded'];

$title = 'PUPFix · ' . $labels[$report];
$scopeBits = [];
if ($building !== '') $scopeBits[] = 'Building: ' . $building;
if ($roomF !== '')    $scopeBits[] = 'Room: ' . $roomF;
if ($catF && ($c = q('SELECT name FROM inventory_categories WHERE id = ?', [$catF])->fetch())) $scopeBits[] = 'Category: ' . $c['name'];
$scope = $scopeBits ? implode(' · ', $scopeBits) : 'All buildings, rooms and categories';
$file = 'pupfix-inventory-' . $report . '-' . date('Ymd');
$orderSql = isset($sorts[$sort]) ? $sorts[$sort] . ' ' . $dir . ', ' . $default : $default;
if ($export) $flatRows = array_map(fn($r) => array_values($r), q("$select $base $group ORDER BY $orderSql", $p)->fetchAll());

if ($export === 'csv')   inv_csv($file . '.csv', $headers, $flatRows);
if ($export === 'excel') inv_excel($file . '.xls', $title, $headers, $flatRows);

if ($export === 'print') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . e($title) . '</title><style>
      body{font:13px/1.5 Inter,Arial,sans-serif;color:#222;margin:24px}
      h1{font:700 20px Georgia,serif;margin:0 0 4px} h2{font:600 13px Inter,Arial;margin:0 0 2px;color:#555}
      table{width:100%;border-collapse:collapse;margin-top:14px} th,td{border:1px solid #bbb;padding:5px 7px;text-align:left}
      th{background:#f0e9dd} .muted{color:#666} .print-bar{margin-bottom:10px}
      @media print{.print-bar{display:none}}
    </style></head><body onload="window.print()">
      <div class="print-bar"><button onclick="window.print()">Print / Save as PDF</button></div>
      <h1>PUPFix – Classroom Facilities &amp; Equipment Inventory</h1>
      <h2>' . e($labels[$report]) . '</h2>
      <p class="muted">' . e($scope) . ' · Generated ' . e(date('M j, Y g:i A')) . ' · by ' . e($me['full_name']) . '</p>
      <table><thead><tr>';
    foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($flatRows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>' . e((string)$c) . '</td>'; echo '</tr>'; }
    if (!$flatRows) echo '<tr><td colspan="' . count($headers) . '">No records.</td></tr>';
    echo '</tbody></table></body></html>';
    exit;
}

$total = (int)q("SELECT COUNT(*) FROM ($select $base $group) t", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("$select $base $group ORDER BY $orderSql LIMIT $per OFFSET $off", $p)->fetchAll();

$buildings = inv_buildings();
$cats = inv_categories();
$pageTitle = 'Inventory reports'; $active = 'inv_reports'; $invTab = 'reports';
$q2 = $_GET; unset($q2['export']);
$exportUrl = fn(string $kind) => '?' . e(http_build_query(array_merge($q2, ['export' => $kind])));
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php'; ?>
<div class="toolbar">
  <div><h2 style="margin:0">Inventory reports</h2><p class="muted" style="margin:.2rem 0 0"><?= e($labels[$report]) ?> · <?= e($scope) ?></p></div>
  <div class="row-actions">
    <a class="btn btn-light" href="<?= $exportUrl('csv') ?>">Export CSV</a>
    <a class="btn btn-light" href="<?= $exportUrl('excel') ?>">Export Excel</a>
    <a class="btn btn-primary" href="<?= $exportUrl('print') ?>" target="_blank" rel="noopener">PDF / Print</a>
  </div>
</div>

<form class="filters card" method="get">
  <select name="report"><?php foreach ($labels as $k => $l): ?><option value="<?= $k ?>" <?= $report === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select name="building"><option value="">All buildings</option><?php foreach ($buildings as $b): ?><option <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <input type="search" name="room" value="<?= e($roomF) ?>" placeholder="Room">
  <select name="category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $catF === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <input type="search" name="q" value="<?= e($sq) ?>" placeholder="Search item, remarks or conducted by">
  <select name="sort"><option value="">Sort: Default</option><?php foreach ($sorts as $k => $expr): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($sortLabels[$k] ?? ucfirst($k)) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
  <?= per_page($per) ?>
  <button class="btn btn-primary">Generate</button><a class="btn btn-light" href="?">Clear</a>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><?php foreach (array_values($r) as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr><?php endforeach;
  if (!$rows) echo empty_row(count($headers), 'No inventory records match this report.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'row') ?></span><span><?= e($scope) ?></span></div></div>
<?= pager($page, $pages) ?>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
