<?php
/**
 * Inventory audit trail: every added, updated or deleted inventory record with
 * the previous and new condition counts, who changed it and when.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');

$qs      = trim($_GET['q'] ?? '');
$itemId  = (int)($_GET['item'] ?? 0);
$action  = $_GET['action'] ?? '';
$building = trim($_GET['building'] ?? '');
$roomF   = trim($_GET['room'] ?? '');
$from    = trim($_GET['from'] ?? '');
$to      = trim($_GET['to'] ?? '');
$sort    = $_GET['sort'] ?? 'new';
$per     = (int)($_GET['per'] ?? 25);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 25;

$where = ['1=1']; $p = [];
if ($qs !== '')     { $where[] = '(h.item_name LIKE ? OR h.remarks LIKE ? OR h.changed_by_name LIKE ?)'; $like = "%$qs%"; array_push($p, $like, $like, $like); }
if ($itemId)        { $where[] = 'h.item_id = ?'; $p[] = $itemId; }
if (in_array($action, ['added', 'updated', 'deleted'], true)) { $where[] = 'h.action = ?'; $p[] = $action; }
if ($building !== '') { $where[] = 'h.building = ?'; $p[] = $building; }
if ($roomF !== '')  { $where[] = 'h.room LIKE ?'; $p[] = "%$roomF%"; }
if ($from !== '' && ymd_valid($from)) { $where[] = 'h.created_at >= ?'; $p[] = $from . ' 00:00:00'; }
if ($to !== '' && ymd_valid($to))     { $where[] = 'h.created_at <= ?'; $p[] = $to . ' 23:59:59'; }

$w = implode(' AND ', $where);
$order = $sort === 'old' ? 'h.id ASC' : 'h.id DESC';
$total = (int)q("SELECT COUNT(*) FROM inventory_history h WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT h.*, u.full_name AS by_name FROM inventory_history h LEFT JOIN users u ON u.id = h.changed_by WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p)->fetchAll();
$sum = q("SELECT COUNT(*) total, COALESCE(SUM(action='added'),0) added, COALESCE(SUM(action='updated'),0) updated, COALESCE(SUM(action='deleted'),0) deleted FROM inventory_history")->fetch();
$buildings = inv_buildings();
$pageTitle = 'Inventory history'; $active = 'inv_history'; $invTab = 'history';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors ?? [] as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="stats">
  <?= stat_card('History entries', $sum['total'], 'All recorded changes', 'clock', 'admin/inventory_history.php') ?>
  <?= stat_card('Items added', $sum['added'], 'New inventory records', 'plus', 'admin/inventory_history.php?action=added') ?>
  <?= stat_card('Records updated', $sum['updated'], 'Quantity / condition changes', 'tool', 'admin/inventory_history.php?action=updated') ?>
  <?= stat_card('Records deleted', $sum['deleted'], 'Removed records kept in history', 'shield', 'admin/inventory_history.php?action=deleted') ?>
</div>

<div class="toolbar">
  <div><h2 style="margin:0">Inventory history</h2><p class="muted" style="margin:.2rem 0 0">Previous and updated quantities are kept for every change so records stay accountable.</p></div>
  <a class="btn btn-light" href="<?= url('admin/facilities.php') ?>">Facilities inventory</a>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search item, remarks or person">
  <select name="action"><option value="">Any action</option><option value="added" <?= $action === 'added' ? 'selected' : '' ?>>Added</option><option value="updated" <?= $action === 'updated' ? 'selected' : '' ?>>Updated</option><option value="deleted" <?= $action === 'deleted' ? 'selected' : '' ?>>Deleted</option></select>
  <select name="building"><option value="">All buildings</option><?php foreach ($buildings as $b): ?><option <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <input type="search" name="room" value="<?= e($roomF) ?>" placeholder="Room">
  <label class="inline">From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="inline">To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <select name="sort"><option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Newest first</option><option value="old" <?= $sort === 'old' ? 'selected' : '' ?>>Oldest first</option></select>
  <select name="per" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>

<?php if ($itemId): ?><p class="muted">Showing the history of one inventory record. <a href="<?= url('admin/inventory_history.php') ?>">Show all changes</a>.</p><?php endif; ?>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>When</th><th>Action</th><th>Item</th><th>Building</th><th>Room</th><th>Change (before → after)</th><th>Remarks</th><th>Changed by</th></tr></thead><tbody>
  <?php foreach ($rows as $h): ?>
    <tr>
      <td><?= e(fdt($h['created_at'])) ?></td>
      <td><?= badge($h['action']) ?></td>
      <td><strong><?= e($h['item_name']) ?></strong></td>
      <td><?= e($h['building'] ?: '—') ?></td>
      <td><?= e($h['room']) ?></td>
      <td><?= e(hist_change($h)) ?></td>
      <td><?= e($h['remarks'] ?: '—') ?></td>
      <td><?= e($h['changed_by_name'] ?: ($h['by_name'] ?: 'System')) ?></td>
    </tr>
  <?php endforeach; if (!$rows) echo empty_row(8, 'No inventory changes match these filters.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span>Showing <?= $total ? $off + 1 : 0 ?> to <?= $off + count($rows) ?> of <?= $total ?> entr<?= $total === 1 ? 'y' : 'ies' ?></span><span><?= (int)$sum['total'] ?> changes recorded in total</span></div></div>
<?= pager($page, $pages) ?>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
