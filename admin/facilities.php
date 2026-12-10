<?php

/**
 * Facilities & equipment inventory: every classroom item (furniture, electrical,
 * technology, fixtures, safety) per room with good / damaged / broken / missing
 * counts, photo evidence, search, filters, sorting and pagination.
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
        $roomId  = (int)($_POST['room_id'] ?? 0);
        $typeId  = (int)($_POST['item_type_id'] ?? 0);
        $good    = max(0, (int)($_POST['good_qty'] ?? 0));
        $damaged = max(0, (int)($_POST['damaged_qty'] ?? 0));
        $broken  = max(0, (int)($_POST['broken_qty'] ?? 0));
        $missing = max(0, (int)($_POST['missing_qty'] ?? 0));
        $date    = trim($_POST['inventory_date'] ?? '');
        $by      = trim($_POST['conducted_by'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        $room = $roomId ? inv_room($roomId) : null;
        $type = $typeId ? q('SELECT t.*, c.name AS category FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id WHERE t.id = ?', [$typeId])->fetch() : null;
        if (!$room) $errors[] = 'Choose the room this item belongs to.';
        if (!$type) $errors[] = 'Choose the item from the list of inventory items.';
        if (!ymd_valid($date)) $errors[] = 'Choose a valid inventory date.';
        if ($by === '' || mb_strlen($by) > 120) $errors[] = 'The person who conducted the inventory is required (up to 120 characters).';
        if (mb_strlen($remarks) > 500) $errors[] = 'Remarks can be up to 500 characters.';
        if (($damaged > 0 || $broken > 0) && $remarks === '') $errors[] = 'Damaged and broken items need a written explanation in the remarks.';
        if (!$errors && q('SELECT id FROM inventory_items WHERE room_id = ? AND item_type_id = ? AND id <> ?', [$roomId, $typeId, $id])->fetch()) {
            $errors[] = 'That item is already recorded for this room. Edit the existing record instead of adding a duplicate.';
        }

        $newPhoto = null;
        if (!$errors) {
            $old = $act === 'edit' ? q('SELECT photo FROM inventory_items WHERE id = ?', [$id])->fetch() : null;
            [$newPhoto, $imgErr] = store_optional_image('photo');
            if ($imgErr) $errors[] = $imgErr;
        }
        if (!$errors) {
            $total    = $good + $damaged + $broken + $missing; // Total = Good + Damaged + Broken + Missing
            $after    = ['good' => $good, 'damaged' => $damaged, 'broken' => $broken, 'missing' => $missing];
            $building = $room['building']; $roomName = $room['name']; $itemName = $type['name'];
            if ($act === 'add') {
                $photo = $newPhoto;
                q('INSERT INTO inventory_items (room_id, category_id, item_type_id, item_name, good_qty, damaged_qty, broken_qty, missing_qty, total_qty, inventory_date, conducted_by, remarks, photo, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$roomId, $type['category_id'], $typeId, $itemName, $good, $damaged, $broken, $missing, $total, $date, $by, $remarks ?: null, $photo, $me['id']]);
                $newId = (int)db()->lastInsertId();
                inv_log($newId, $building, $roomName, $itemName, 'added', null, $after, $remarks ?: 'Item recorded', (int)$me['id'], $me['full_name']);
                flash('success', $itemName . ' recorded for ' . $roomName . '.');
            } else {
                $row = q('SELECT i.*, r.building, r.name AS room FROM inventory_items i JOIN rooms r ON r.id = i.room_id WHERE i.id = ?', [$id])->fetch();
                if (!$row) { flash('error', 'That record was not found.'); redirect('admin/facilities.php'); }
                $photo = $newPhoto ?: $row['photo'];
                if ($newPhoto && $row['photo']) @unlink(UPLOAD_DIR . basename($row['photo']));
                q('UPDATE inventory_items SET room_id=?, category_id=?, item_type_id=?, item_name=?, good_qty=?, damaged_qty=?, broken_qty=?, missing_qty=?, total_qty=?, inventory_date=?, conducted_by=?, remarks=?, photo=? WHERE id=?',
                    [$roomId, $type['category_id'], $typeId, $itemName, $good, $damaged, $broken, $missing, $total, $date, $by, $remarks ?: null, $photo, $id]);
                $before = ['good' => (int)$row['good_qty'], 'damaged' => (int)$row['damaged_qty'], 'broken' => (int)$row['broken_qty'], 'missing' => (int)$row['missing_qty']];
                inv_log($id, $building, $roomName, $itemName, 'updated', $before, $after, $remarks ?: 'Record updated', (int)$me['id'], $me['full_name']);
                flash('success', 'Inventory record updated.');
            }
            redirect('admin/facilities.php');
        }
    } elseif ($act === 'delete') {
        $row = q('SELECT i.*, r.building, r.name AS room FROM inventory_items i JOIN rooms r ON r.id = i.room_id WHERE i.id = ?', [$id])->fetch();
        if ($row) {
            $before = ['good' => (int)$row['good_qty'], 'damaged' => (int)$row['damaged_qty'], 'broken' => (int)$row['broken_qty'], 'missing' => (int)$row['missing_qty']];
            inv_log($id, $row['building'], $row['room'], $row['item_name'], 'deleted', $before, null, 'Record deleted', (int)$me['id'], $me['full_name']);
            q('DELETE FROM inventory_items WHERE id = ?', [$id]);
            if ($row['photo']) @unlink(UPLOAD_DIR . basename($row['photo']));
            flash('success', 'Inventory record deleted.');
        }
        redirect('admin/facilities.php');
    }
}

$qs        = trim($_GET['q'] ?? '');
$building  = trim($_GET['building'] ?? '');
$roomF     = trim($_GET['room'] ?? '');
$category  = (int)($_GET['category'] ?? 0);
$condition = $_GET['condition'] ?? '';
$dateF     = trim($_GET['date'] ?? '');
$sort      = $_GET['sort'] ?? 'date';
$dir       = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$per       = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;

$where = ['1=1']; $p = [];
if ($qs !== '') {
    $like = "%$qs%";
    $where[] = '(i.item_name LIKE ? OR r.building LIKE ? OR r.name LIKE ? OR c.name LIKE ?)';
    array_push($p, $like, $like, $like, $like);
}
if ($building !== '') { $where[] = 'r.building = ?'; $p[] = $building; }
if ($roomF !== '')    { $where[] = 'r.name LIKE ?'; $p[] = "%$roomF%"; }
if ($category)        { $where[] = 'i.category_id = ?'; $p[] = $category; }
if (isset(INV_COND_COLS[$condition])) $where[] = 'i.' . INV_COND_COLS[$condition] . ' > 0';
if ($dateF !== '' && ymd_valid($dateF)) { $where[] = 'i.inventory_date = ?'; $p[] = $dateF; }

$orders = ['item' => 'i.item_name', 'category' => 'c.name', 'building' => 'r.building', 'room' => 'r.name',
    'total' => 'i.total_qty', 'good' => 'i.good_qty', 'damaged' => 'i.damaged_qty', 'broken' => 'i.broken_qty',
    'missing' => 'i.missing_qty', 'condition' => '(i.broken_qty + i.damaged_qty)', 'date' => 'i.inventory_date'];
$orderCol = $orders[$sort] ?? $orders['date'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM inventory_items i JOIN rooms r ON r.id = i.room_id JOIN inventory_categories c ON c.id = i.category_id WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT i.*, r.building, r.name AS room, c.name AS category, u.full_name AS added_by
        FROM inventory_items i JOIN rooms r ON r.id = i.room_id JOIN inventory_categories c ON c.id = i.category_id
        LEFT JOIN users u ON u.id = i.created_by WHERE $w ORDER BY $orderCol $dir, i.id DESC LIMIT $per OFFSET $off", $p)->fetchAll();

$sum       = inv_totals();
$buildings = inv_buildings();
$cats      = inv_categories();
$types     = inv_item_types();
$roomList  = inv_rooms();
$sortOpts  = ['item' => 'Item name (A–Z)', 'category' => 'Category', 'building' => 'Building', 'room' => 'Room',
    'total' => 'Total quantity', 'good' => 'Good', 'damaged' => 'Damaged', 'broken' => 'Broken', 'missing' => 'Missing',
    'condition' => 'Condition (worst first)', 'date' => 'Inventory date'];
$sortLink = fn(string $key, string $label): string => sort_link($key, $label, $sort, $dir);
$pageTitle = 'Facilities Inventory'; $active = 'inventory_mgmt'; $invTab = 'facilities';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="stats stats-6">
  <?= stat_card('Inventory records', $sum['records'], 'Items counted in rooms', 'box', 'admin/facilities.php') ?>
  <?= stat_card('Total quantity', $sum['total'], 'All items combined', 'grid', 'admin/facilities.php?sort=total&dir=desc') ?>
  <?= stat_card('Good items', $sum['good'], 'Ready to use', 'check', 'admin/facilities.php?condition=good') ?>
  <?= stat_card('Damaged items', $sum['damaged'], 'Usable but damaged', 'tool', 'admin/facilities.php?condition=damaged') ?>
  <?= stat_card('Broken items', $sum['broken'], 'Not usable', 'shield', 'admin/facilities.php?condition=broken') ?>
  <?= stat_card('Missing items', $sum['missing'], 'Cannot be located', 'search', 'admin/facilities.php?condition=missing') ?>
</div>

<div class="toolbar">
  <div><h2 style="margin:0">Facilities &amp; equipment inventory</h2><p class="muted" style="margin:.2rem 0 0">Total quantity is calculated automatically: Good + Damaged + Broken + Missing.</p></div>
  <?php if ($roomList): ?><button type="button" class="btn btn-primary" data-open="dlg-item">Record an item</button>
  <?php else: ?><a class="btn btn-primary" href="<?= url('admin/rooms.php') ?>">Add a room first</a><?php endif; ?>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search item, building, room or category">
  <select name="building"><option value="">All buildings</option><?php foreach ($buildings as $b): ?><option <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <input type="search" name="room" value="<?= e($roomF) ?>" placeholder="Room">
  <select name="category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $category === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="condition"><option value="">Any condition</option><?php foreach (INV_CONDITIONS as $k => $lbl): ?><option value="<?= $k ?>" <?= $condition === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select>
  <label class="inline">Inventory date <input type="date" name="date" value="<?= e($dateF) ?>"></label>
  <select name="sort"><?php foreach ($sortOpts as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($l) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
  <select name="per" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr>
    <th><?= $sortLink('item', 'Item') ?></th>
    <th><?= $sortLink('category', 'Category') ?></th>
    <th><?= $sortLink('building', 'Building') ?></th>
    <th><?= $sortLink('room', 'Room') ?></th>
    <th><?= $sortLink('total', 'Total') ?></th>
    <th><?= $sortLink('good', 'Good') ?></th>
    <th><?= $sortLink('damaged', 'Damaged') ?></th>
    <th><?= $sortLink('broken', 'Broken') ?></th>
    <th><?= $sortLink('missing', 'Missing') ?></th>
    <th><?= $sortLink('date', 'Date') ?></th>
    <th>Evidence</th>
    <th>Conducted by</th>
    <th></th>
  </tr></thead><tbody>
  <?php foreach ($rows as $r):
    $rowdata = 'data-id="' . $r['id'] . '" data-room_id="' . $r['room_id'] . '" data-item_type_id="' . $r['item_type_id']
      . '" data-good_qty="' . $r['good_qty'] . '" data-damaged_qty="' . $r['damaged_qty'] . '" data-broken_qty="' . $r['broken_qty']
      . '" data-missing_qty="' . $r['missing_qty'] . '" data-inventory_date="' . e($r['inventory_date']) . '" data-conducted_by="' . e($r['conducted_by'])
      . '" data-remarks="' . e((string)$r['remarks']) . '" data-title="Edit inventory record"'; ?>
    <tr>
      <td><strong><?= e($r['item_name']) ?></strong><?= $r['remarks'] ? '<br><small class="muted">' . e($r['remarks']) . '</small>' : '' ?></td>
      <td><?= e($r['category']) ?></td>
      <td><?= e($r['building']) ?></td>
      <td><?= e($r['room']) ?></td>
      <td><strong><?= (int)$r['total_qty'] ?></strong></td>
      <td><?= (int)$r['good_qty'] ?></td>
      <td><?= $r['damaged_qty'] ? '<span class="badge b-damaged">' . (int)$r['damaged_qty'] . '</span>' : '0' ?></td>
      <td><?= $r['broken_qty'] ? '<span class="badge b-broken">' . (int)$r['broken_qty'] . '</span>' : '0' ?></td>
      <td><?= $r['missing_qty'] ? '<span class="badge b-missing">' . (int)$r['missing_qty'] . '</span>' : '0' ?></td>
      <td><?= e(fdate($r['inventory_date'])) ?></td>
      <td><?= $r['photo'] ? '<a href="' . url('item_image.php?id=' . $r['id']) . '" target="_blank" rel="noopener"><img src="' . url('item_image.php?id=' . $r['id']) . '" alt="Evidence" style="width:64px;height:50px;object-fit:cover;border-radius:8px;border:1px solid var(--line)"></a>' : '<small class="muted">—</small>' ?></td>
      <td><?= e($r['conducted_by']) ?><br><small class="muted">by <?= e($r['added_by'] ?: '—') ?></small></td>
      <td class="row-actions">
        <button type="button" class="btn btn-light btn-sm" data-open="dlg-item" data-action="edit" <?= $rowdata ?>>Edit</button>
        <a class="btn btn-light btn-sm" href="<?= url('admin/inventory_history.php?item=' . $r['id']) ?>">History</a>
        <form method="post" data-confirm="Delete the <?= e($r['item_name']) ?> record for <?= e($r['room']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; if (!$rows) echo empty_row(13, 'No inventory records match these filters.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span>Showing <?= $total ? $off + 1 : 0 ?> to <?= $off + count($rows) ?> of <?= $total ?> record<?= $total === 1 ? '' : 's' ?></span><span><?= (int)$sum['records'] ?> records · <?= (int)$sum['total'] ?> items across <?= (int)$sum['rooms'] ?> rooms</span></div></div>
<?= pager($page, $pages) ?>

<dialog id="dlg-item">
  <form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id">
    <h3 data-text="title">Record an item</h3>
    <div class="form-grid">
      <div class="span-2"><label for="it_room">Room</label>
        <select id="it_room" name="room_id" required>
          <option value="">Choose a room…</option>
          <?php foreach ($roomList as $rm): ?><option value="<?= $rm['id'] ?>"><?= e($rm['building']) ?> — <?= e($rm['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="span-2"><label for="it_type">Inventory item</label>
        <select id="it_type" name="item_type_id" required>
          <option value="">Choose an item…</option>
          <?php foreach ($cats as $c): $its = array_filter($types, fn($t) => (int)$t['category_id'] === (int)$c['id']);
            if (!$its) continue; ?><optgroup label="<?= e($c['name']) ?>"><?php foreach ($its as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></div>
      <div><label for="it_good">Good</label><input id="it_good" name="good_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="it_damaged">Damaged</label><input id="it_damaged" name="damaged_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="it_broken">Broken</label><input id="it_broken" name="broken_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="it_missing">Missing</label><input id="it_missing" name="missing_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label>Total quantity</label><input id="it_total" value="0" disabled><small class="muted">Calculated automatically</small></div>
      <div><label for="it_date">Inventory date</label><input id="it_date" name="inventory_date" type="date" value="<?= date('Y-m-d') ?>" required></div>
      <div><label for="it_by">Conducted by</label><input id="it_by" name="conducted_by" maxlength="120" required></div>
      <div class="span-2"><label for="it_remarks">Remarks <span class="muted">(required for damaged or broken items)</span></label><textarea id="it_remarks" name="remarks" rows="3" maxlength="500"></textarea></div>
      <div class="span-2"><label for="it_photo">Photo evidence <span class="muted">(optional)</span></label><input id="it_photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"><small class="muted">JPG, PNG or WebP up to <?= (int)(MAX_UPLOAD_BYTES / 1048576) ?> MB. New upload replaces the previous photo.</small></div>
    </div>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save record</button></div>
  </form>
</dialog>
<script>
  var itemForm = document.querySelector('#dlg-item form'), sumInputs = itemForm.querySelectorAll('[data-sum]');
  function sumItems() { var t = 0; sumInputs.forEach(function (i) { t += Math.max(0, parseInt(i.value, 10) || 0); }); document.getElementById('it_total').value = t; }
  sumInputs.forEach(function (i) { i.addEventListener('input', sumItems); });
  document.querySelectorAll('[data-open="dlg-item"]').forEach(function (b) { b.addEventListener('click', function () { setTimeout(sumItems, 0); }); });
  sumItems();
</script>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
