<?php
/**
 * Room registry: every classroom / room of the school. Add, edit and remove
 * rooms, and see the facilities-inventory totals collected for each room.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

    if ($act === 'add' || $act === 'edit') {
        $building = trim($_POST['building'] ?? '');
        $name     = trim($_POST['name'] ?? '');
        $notes    = trim($_POST['notes'] ?? '');
        if ($building === '' || mb_strlen($building) > 100) $errors[] = 'Building name is required (up to 100 characters).';
        if ($name === '' || mb_strlen($name) > 100)         $errors[] = 'Room number or name is required (up to 100 characters).';
        if (mb_strlen($notes) > 255) $errors[] = 'Notes can be up to 255 characters.';
        if (!$errors && q('SELECT id FROM rooms WHERE building = ? AND name = ? AND id <> ?', [$building, $name, $id])->fetch()) {
            $errors[] = 'That room already exists in this building. Edit the existing room instead.';
        }
        if (!$errors) {
            if ($act === 'add') { q('INSERT INTO rooms (building, name, notes) VALUES (?,?,?)', [$building, $name, $notes]); flash('success', 'Room ' . $name . ' added.'); }
            else { q('UPDATE rooms SET building = ?, name = ?, notes = ? WHERE id = ?', [$building, $name, $notes, $id]); flash('success', 'Room updated.'); }
            redirect('admin/rooms.php');
        }
    } elseif ($act === 'delete') {
        $items = (int)q('SELECT COUNT(*) FROM inventory_items WHERE room_id = ?', [$id])->fetchColumn();
        if ($items > 0) {
            flash('error', 'This room still has inventory records. Move or delete them before removing the room.');
        } else {
            try { q('DELETE FROM rooms WHERE id = ?', [$id]); flash('success', 'Room deleted.'); }
            catch (PDOException $e) { flash('error', 'This room is still linked to other records, so it cannot be removed.'); }
        }
        redirect('admin/rooms.php');
    }
}

$qs       = trim($_GET['q'] ?? '');
$building = trim($_GET['building'] ?? '');
$instat   = $_GET['instat'] ?? '';             // recorded (has inventory) | pending (none yet)
$sort     = $_GET['sort'] ?? 'building';
$dir      = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
$per      = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;

$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(r.building LIKE ? OR r.name LIKE ? OR r.notes LIKE ?)'; $like = "%$qs%"; array_push($p, $like, $like, $like); }
if ($building !== '') { $where[] = 'r.building = ?'; $p[] = $building; }
if ($instat === 'recorded')    $where[] = 'EXISTS (SELECT 1 FROM inventory_items i WHERE i.room_id = r.id)';
elseif ($instat === 'pending') $where[] = 'NOT EXISTS (SELECT 1 FROM inventory_items i WHERE i.room_id = r.id)';
$orders = ['building' => 'r.building', 'name' => 'r.name', 'items' => 'items', 'total' => 'total', 'damaged' => 'damaged', 'broken' => 'broken', 'created' => 'r.created_at'];
$orderCol = $orders[$sort] ?? $orders['building'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM rooms r WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT r.*,
        (SELECT COUNT(*) FROM inventory_items i WHERE i.room_id = r.id) AS items,
        (SELECT COALESCE(SUM(i.total_qty),0) FROM inventory_items i WHERE i.room_id = r.id) AS total,
        (SELECT COALESCE(SUM(i.good_qty),0) FROM inventory_items i WHERE i.room_id = r.id) AS good,
        (SELECT COALESCE(SUM(i.damaged_qty),0) FROM inventory_items i WHERE i.room_id = r.id) AS damaged,
        (SELECT COALESCE(SUM(i.broken_qty),0) FROM inventory_items i WHERE i.room_id = r.id) AS broken,
        (SELECT COALESCE(SUM(i.missing_qty),0) FROM inventory_items i WHERE i.room_id = r.id) AS missing
    FROM rooms r WHERE $w ORDER BY $orderCol $dir, r.name LIMIT $per OFFSET $off", $p)->fetchAll();
$sum = q('SELECT COUNT(*) rooms, COALESCE(SUM(total_qty),0) total FROM inventory_items')->fetch();
$buildingsCount = (int)q("SELECT COUNT(DISTINCT building) FROM rooms WHERE building <> ''")->fetchColumn();
$itemTypes = (int)q('SELECT COUNT(*) FROM inventory_item_types')->fetchColumn();
$buildingList = inv_buildings();
$roomBuildings = array_column(q('SELECT DISTINCT building FROM rooms WHERE building <> "" ORDER BY building')->fetchAll(), 'building');
$sortLink = fn(string $key, string $label): string => sort_link($key, $label, $sort, $dir);
$pageTitle = 'Room Management'; $active = 'inventory_mgmt'; $invTab = 'rooms';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="stats">
  <?= stat_card('Buildings', $buildingsCount, 'Buildings with rooms', 'building', 'admin/rooms.php') ?>
  <?= stat_card('Rooms', $sum['rooms'], 'Registered classrooms', 'grid', 'admin/rooms.php') ?>
  <?= stat_card('Items recorded', $sum['total'], 'Across all rooms', 'box', 'admin/facilities.php') ?>
  <?= stat_card('Item types', $itemTypes, 'Available to record', 'folder', 'admin/inventory_categories.php') ?>
</div>

<div class="toolbar">
  <div><h2 style="margin:0">Rooms</h2><p class="muted" style="margin:.2rem 0 0">Every classroom of the school and its recorded facilities.</p></div>
  <button type="button" class="btn btn-primary" data-open="dlg-room">Add a room</button>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search room number, name or building">
  <select name="building"><option value="">All buildings</option><?php foreach ($roomBuildings as $b): ?><option value="<?= e($b) ?>" <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <select name="instat"><option value="">Any inventory status</option><option value="recorded" <?= $instat === 'recorded' ? 'selected' : '' ?>>Inventory recorded</option><option value="pending" <?= $instat === 'pending' ? 'selected' : '' ?>>Awaiting inventory</option></select>
  <select name="sort"><?php foreach (['building' => 'Building', 'name' => 'Room', 'items' => 'Items recorded', 'total' => 'Total quantity', 'damaged' => 'Damaged', 'broken' => 'Broken', 'created' => 'Date created'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($l) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
  <select name="per" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr>
    <th><?= $sortLink('building', 'Building') ?></th>
    <th><?= $sortLink('name', 'Room') ?></th>
    <th><?= $sortLink('items', 'Items') ?></th>
    <th><?= $sortLink('total', 'Total qty') ?></th>
    <th>Good</th>
    <th><?= $sortLink('damaged', 'Damaged') ?></th>
    <th><?= $sortLink('broken', 'Broken') ?></th>
    <th>Missing</th>
    <th><?= $sortLink('created', 'Created') ?></th>
    <th>Notes</th>
    <th></th>
  </tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['building']) ?></td>
      <td><strong><?= e($r['name']) ?></strong></td>
      <td><?= (int)$r['items'] ?></td>
      <td><strong><?= (int)$r['total'] ?></strong></td>
      <td><?= (int)$r['good'] ?></td>
      <td><?= $r['damaged'] ? '<span class="badge b-damaged">' . (int)$r['damaged'] . '</span>' : '0' ?></td>
      <td><?= $r['broken'] ? '<span class="badge b-broken">' . (int)$r['broken'] . '</span>' : '0' ?></td>
      <td><?= $r['missing'] ? '<span class="badge b-missing">' . (int)$r['missing'] . '</span>' : '0' ?></td>
      <td><?= e(fdate($r['created_at'])) ?></td>
      <td><?= e($r['notes'] ?: '—') ?></td>
      <td class="row-actions">
        <a class="btn btn-light btn-sm" href="<?= url('admin/room_view.php?id=' . $r['id']) ?>">View inventory</a>
        <button type="button" class="btn btn-light btn-sm" data-open="dlg-room" data-action="edit" data-id="<?= $r['id'] ?>" data-building="<?= e($r['building']) ?>" data-name="<?= e($r['name']) ?>" data-notes="<?= e($r['notes']) ?>" data-title="Edit room">Edit</button>
        <form method="post" data-confirm="Delete room <?= e($r['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; if (!$rows) echo empty_row(11, 'No rooms match your search or filters.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'room') ?></span><span><?= (int)$sum['rooms'] ?> rooms · <?= (int)$sum['total'] ?> items recorded</span></div></div>
<?= pager($page, $pages) ?>

<dialog id="dlg-room">
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id">
    <h3 data-text="title">Add a room</h3>
    <label for="rm_building">Building</label><input id="rm_building" name="building" list="dl-rooms-buildings" maxlength="100" required>
    <label for="rm_name">Room number or name</label><input id="rm_name" name="name" maxlength="100" placeholder="e.g. 101, Science Lab" required>
    <label for="rm_notes">Notes <span class="muted">(optional)</span></label><textarea id="rm_notes" name="notes" rows="2" maxlength="255"></textarea>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save room</button></div>
  </form>
</dialog>
<datalist id="dl-rooms-buildings"><?php foreach ($buildingList as $b): ?><option value="<?= e($b) ?>"><?php endforeach; ?></datalist>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
