<?php

/**
 * Inventory Management hub: one main module for every inventory function.
 * Aggregated overview with internal tabs for chairs, broken chairs, facilities,
 * rooms and category management.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');

$chairs = q('SELECT COUNT(*) rooms, COALESCE(SUM(total_chairs),0) total, COALESCE(SUM(good_chairs),0) good,
        COALESCE(SUM(damaged_chairs),0) damaged, COALESCE(SUM(broken_chairs),0) broken FROM inventory_rooms')->fetch();
$bc = q("SELECT COUNT(*) total, COALESCE(SUM(status='Verified'),0) verified, COALESCE(SUM(status='Pending Verification'),0) pending,
        COALESCE(SUM(status='Rejected'),0) rejected FROM broken_chairs")->fetch();
$fac = inv_totals();
$roomsCount = (int)q('SELECT COUNT(*) FROM rooms')->fetchColumn();
$catsCount  = (int)q('SELECT COUNT(*) FROM inventory_categories')->fetchColumn();
$typesCount = (int)q('SELECT COUNT(*) FROM inventory_item_types')->fetchColumn();
$totalItems = (int)$chairs['total'] + (int)$fac['total'];

$chairsByBuilding = array_column(q('SELECT building, COALESCE(SUM(total_chairs),0) c FROM inventory_rooms GROUP BY building ORDER BY c DESC LIMIT 8')->fetchAll(), 'c', 'building');

$invTab = 'overview';
$pageTitle = 'Inventory Management'; $active = 'inventory_mgmt';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors ?? [] as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="toolbar">
  <div><h2 style="margin:0">Inventory overview</h2><p class="muted" style="margin:.2rem 0 0">A single view of every chair, facility, room and category across the school.</p></div>
  <div class="row-actions"><a class="btn btn-light" href="<?= url('admin/inventory_reports.php') ?>">Reports</a><a class="btn btn-light" href="<?= url('admin/inventory_history.php') ?>">Activity logs</a></div>
</div>

<div class="stats stats-6">
  <?= stat_card('Total items', $totalItems, 'Chairs + facilities', 'box', 'admin/facilities.php?sort=total&dir=desc') ?>
  <?= stat_card('Total chairs', $chairs['total'], 'Across ' . (int)$chairs['rooms'] . ' rooms', 'chair', 'admin/inventory.php?sort=total&dir=desc') ?>
  <?= stat_card('Broken chairs', $bc['total'], (int)$bc['verified'] . ' verified', 'shield', 'admin/broken_chairs.php') ?>
  <?= stat_card('Facilities', $fac['records'], 'Item records in rooms', 'grid', 'admin/facilities.php') ?>
  <?= stat_card('Total rooms', $roomsCount, 'Registered classrooms', 'building', 'admin/rooms.php') ?>
  <?= stat_card('Categories', $catsCount, $typesCount . ' item types', 'folder', 'admin/inventory_categories.php') ?>
</div>

<div class="stats">
  <?= stat_card('Good items', $fac['good'], 'Ready to use', 'check', 'admin/facilities.php?condition=good') ?>
  <?= stat_card('Damaged items', $fac['damaged'], 'Usable but damaged', 'tool', 'admin/facilities.php?condition=damaged') ?>
  <?= stat_card('Broken items', $fac['broken'], 'Not usable', 'shield', 'admin/facilities.php?condition=broken') ?>
  <?= stat_card('Missing items', $fac['missing'], 'Cannot be located', 'search', 'admin/facilities.php?condition=missing') ?>
</div>

<div class="chart-grid">
  <div class="card"><div class="chart-head"><h3>Chairs by building</h3></div><?= $chairsByBuilding ? bar_chart($chairsByBuilding) : '<p class="empty">No chair inventory recorded yet.</p>' ?></div>
  <?= donut_card('Item condition distribution', ['Good' => [(int)$fac['good'], '#14754a'], 'Damaged' => [(int)$fac['damaged'], '#a14a0a'], 'Broken' => [(int)$fac['broken'], '#a22b2b'], 'Missing' => [(int)$fac['missing'], '#4a3aa3']], 'Total items') ?>
</div>

<div class="card-head" style="margin-bottom:.7rem"><h3>Inventory management</h3></div>
<div class="mod-grid">
  <a class="mod-card" href="<?= url('admin/inventory.php') ?>"><span class="mc-ico"><?= icon('chair') ?></span><span><strong>Chair Inventory</strong><small>Room-by-room chair counts &amp; conditions</small></span></a>
  <a class="mod-card" href="<?= url('admin/broken_chairs.php') ?>"><span class="mc-ico"><?= icon('shield') ?></span><span><strong>Broken Chairs</strong><small>Reports, photo evidence &amp; verification</small></span></a>
  <a class="mod-card" href="<?= url('admin/facilities.php') ?>"><span class="mc-ico"><?= icon('box') ?></span><span><strong>Facilities Inventory</strong><small>Furniture, electrical, technology &amp; more</small></span></a>
  <a class="mod-card" href="<?= url('admin/rooms.php') ?>"><span class="mc-ico"><?= icon('building') ?></span><span><strong>Room Management</strong><small>Buildings, rooms &amp; room inventories</small></span></a>
  <a class="mod-card" href="<?= url('admin/inventory_categories.php') ?>"><span class="mc-ico"><?= icon('folder') ?></span><span><strong>Category Management</strong><small>Categories &amp; item types</small></span></a>
</div>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
