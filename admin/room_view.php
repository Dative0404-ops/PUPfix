<?php
/**
 * Complete inventory of one room: every furniture, equipment, fixture and
 * safety item recorded for the room, with add / edit / delete and history.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$me = require_login('admin');
$id = (int)($_GET['id'] ?? 0);
$room = inv_room($id);
if (!$room) { flash('error', 'That room was not found.'); redirect('admin/rooms.php'); }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $itemId = (int)($_POST['id'] ?? 0);

    if ($act === 'add' || $act === 'edit') {
        $typeId  = (int)($_POST['item_type_id'] ?? 0);
        $good    = max(0, (int)($_POST['good_qty'] ?? 0));
        $damaged = max(0, (int)($_POST['damaged_qty'] ?? 0));
        $broken  = max(0, (int)($_POST['broken_qty'] ?? 0));
        $missing = max(0, (int)($_POST['missing_qty'] ?? 0));
        $date    = trim($_POST['inventory_date'] ?? '');
        $by      = trim($_POST['conducted_by'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        $type = $typeId ? q('SELECT t.*, c.name AS category FROM inventory_item_types t JOIN inventory_categories c ON c.id = t.category_id WHERE t.id = ?', [$typeId])->fetch() : null;
        if (!$type) $errors[] = 'Choose the item from the list of inventory items.';
        if (!ymd_valid($date)) $errors[] = 'Choose a valid inventory date.';
        if ($by === '' || mb_strlen($by) > 120) $errors[] = 'The person who conducted the inventory is required (up to 120 characters).';
        if (mb_strlen($remarks) > 500) $errors[] = 'Remarks can be up to 500 characters.';
        if (($damaged > 0 || $broken > 0) && $remarks === '') $errors[] = 'Damaged and broken items need a written explanation in the remarks.';
        if (!$errors && q('SELECT id FROM inventory_items WHERE room_id = ? AND item_type_id = ? AND id <> ?', [$id, $typeId, $itemId])->fetch()) {
            $errors[] = 'That item is already recorded for this room. Edit the existing record instead.';
        }
        $newPhoto = null;
        if (!$errors) { [$newPhoto, $imgErr] = store_optional_image('photo'); if ($imgErr) $errors[] = $imgErr; }
        if (!$errors) {
            $total = $good + $damaged + $broken + $missing;
            $after = ['good' => $good, 'damaged' => $damaged, 'broken' => $broken, 'missing' => $missing];
            if ($act === 'add') {
                q('INSERT INTO inventory_items (room_id, category_id, item_type_id, item_name, good_qty, damaged_qty, broken_qty, missing_qty, total_qty, inventory_date, conducted_by, remarks, photo, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$id, $type['category_id'], $typeId, $type['name'], $good, $damaged, $broken, $missing, $total, $date, $by, $remarks ?: null, $newPhoto, $me['id']]);
                $newId = (int)db()->lastInsertId();
                inv_log($newId, $room['building'], $room['name'], $type['name'], 'added', null, $after, $remarks ?: 'Item recorded', (int)$me['id'], $me['full_name']);
                flash('success', $type['name'] . ' recorded for ' . $room['name'] . '.');
            } else {
                $row = q('SELECT * FROM inventory_items WHERE id = ? AND room_id = ?', [$itemId, $id])->fetch();
                if (!$row) { flash('error', 'That record was not found.'); redirect('admin/room_view.php?id=' . $id); }
                $photo = $newPhoto ?: $row['photo'];
                if ($newPhoto && $row['photo']) @unlink(UPLOAD_DIR . basename($row['photo']));
                q('UPDATE inventory_items SET category_id=?, item_type_id=?, item_name=?, good_qty=?, damaged_qty=?, broken_qty=?, missing_qty=?, total_qty=?, inventory_date=?, conducted_by=?, remarks=?, photo=? WHERE id=?',
                    [$type['category_id'], $typeId, $type['name'], $good, $damaged, $broken, $missing, $total, $date, $by, $remarks ?: null, $photo, $itemId]);
                $before = ['good' => (int)$row['good_qty'], 'damaged' => (int)$row['damaged_qty'], 'broken' => (int)$row['broken_qty'], 'missing' => (int)$row['missing_qty']];
                inv_log($itemId, $room['building'], $room['name'], $type['name'], 'updated', $before, $after, $remarks ?: 'Record updated', (int)$me['id'], $me['full_name']);
                flash('success', 'Inventory record updated.');
            }
            redirect('admin/room_view.php?id=' . $id);
        }
    } elseif ($act === 'delete') {
        $row = q('SELECT * FROM inventory_items WHERE id = ? AND room_id = ?', [$itemId, $id])->fetch();
        if ($row) {
            $before = ['good' => (int)$row['good_qty'], 'damaged' => (int)$row['damaged_qty'], 'broken' => (int)$row['broken_qty'], 'missing' => (int)$row['missing_qty']];
            inv_log($itemId, $room['building'], $room['name'], $row['item_name'], 'deleted', $before, null, 'Record deleted', (int)$me['id'], $me['full_name']);
            q('DELETE FROM inventory_items WHERE id = ?', [$itemId]);
            if ($row['photo']) @unlink(UPLOAD_DIR . basename($row['photo']));
            flash('success', 'Inventory record deleted.');
        }
        redirect('admin/room_view.php?id=' . $id);
    }
}

$items = q("SELECT i.*, c.name AS category, u.full_name AS added_by FROM inventory_items i
        JOIN inventory_categories c ON c.id = i.category_id LEFT JOIN users u ON u.id = i.created_by
        WHERE i.room_id = ? ORDER BY c.sort_order, i.item_name", [$id])->fetchAll();
$sum = q('SELECT COUNT(*) items, COALESCE(SUM(total_qty),0) total, COALESCE(SUM(good_qty),0) good, COALESCE(SUM(damaged_qty),0) damaged, COALESCE(SUM(broken_qty),0) broken, COALESCE(SUM(missing_qty),0) missing FROM inventory_items WHERE room_id = ?', [$id])->fetch();
$hist = q("SELECT h.*, u.full_name AS by_name FROM inventory_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.building = ? AND h.room = ? ORDER BY h.id DESC LIMIT 8", [$room['building'], $room['name']])->fetchAll();
$cats  = inv_categories();
$types = inv_item_types();
$pageTitle = 'Room ' . $room['name']; $active = 'inventory_mgmt'; $invTab = 'rooms';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="toolbar">
  <div>
    <p class="muted" style="margin:0"><a href="<?= url('admin/rooms.php') ?>">← All rooms</a></p>
    <h2 style="margin:.2rem 0 0"><?= e($room['building']) ?> · Room <?= e($room['name']) ?></h2>
    <?php if ($room['notes']): ?><p class="muted" style="margin:.2rem 0 0"><?= e($room['notes']) ?></p><?php endif; ?>
  </div>
  <button type="button" class="btn btn-primary" data-open="dlg-item">Record an item</button>
</div>

<div class="stats stats-6">
  <?= stat_card('Item types', $sum['items'], 'Different items recorded', 'box', 'admin/room_view.php?id=' . $id) ?>
  <?= stat_card('Total quantity', $sum['total'], 'All items in this room', 'grid', 'admin/room_view.php?id=' . $id) ?>
  <?= stat_card('Good', $sum['good'], 'Ready to use', 'check', 'admin/room_view.php?id=' . $id) ?>
  <?= stat_card('Damaged', $sum['damaged'], 'Usable but damaged', 'tool', 'admin/room_view.php?id=' . $id) ?>
  <?= stat_card('Broken', $sum['broken'], 'Not usable', 'shield', 'admin/room_view.php?id=' . $id) ?>
  <?= stat_card('Missing', $sum['missing'], 'Cannot be located', 'search', 'admin/room_view.php?id=' . $id) ?>
</div>

<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>Item</th><th>Category</th><th>Total</th><th>Good</th><th>Damaged</th><th>Broken</th><th>Missing</th><th>Date</th><th>Evidence</th><th>Conducted by</th><th></th></tr></thead><tbody>
  <?php foreach ($items as $r):
    $rowdata = 'data-id="' . $r['id'] . '" data-item_type_id="' . $r['item_type_id'] . '" data-good_qty="' . $r['good_qty']
      . '" data-damaged_qty="' . $r['damaged_qty'] . '" data-broken_qty="' . $r['broken_qty'] . '" data-missing_qty="' . $r['missing_qty']
      . '" data-inventory_date="' . e($r['inventory_date']) . '" data-conducted_by="' . e($r['conducted_by'])
      . '" data-remarks="' . e((string)$r['remarks']) . '" data-title="Edit inventory record"'; ?>
    <tr>
      <td><strong><?= e($r['item_name']) ?></strong><?= $r['remarks'] ? '<br><small class="muted">' . e($r['remarks']) . '</small>' : '' ?></td>
      <td><?= e($r['category']) ?></td>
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
        <form method="post" data-confirm="Delete the <?= e($r['item_name']) ?> record?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; if (!$items) echo empty_row(11, 'Nothing recorded in this room yet. Use “Record an item” to begin the inspection.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span><?= (int)$sum['items'] ?> item type<?= (int)$sum['items'] === 1 ? '' : 's' ?> recorded</span><span><a href="<?= url('admin/facilities.php?q=' . urlencode($room['name'])) ?>">Open in facilities inventory</a></span></div></div>

<div class="card"><div class="card-head"><h3>Recent changes for this room</h3><a class="btn btn-light btn-sm" href="<?= url('admin/inventory_history.php?room=' . urlencode($room['name']) . '&building=' . urlencode($room['building'])) ?>">Full history</a></div>
  <?php foreach ($hist as $h): ?>
    <div class="mini-note"><strong><?= badge($h['action']) ?> <?= e($h['item_name']) ?> <small class="muted">· <?= e(fdt($h['created_at'])) ?></small></strong>
      <span><?= e(hist_change($h)) ?> — by <?= e($h['changed_by_name'] ?: ($h['by_name'] ?: 'System')) ?><?= $h['remarks'] ? ' · ' . e($h['remarks']) : '' ?></span></div>
  <?php endforeach; if (!$hist) echo '<p class="empty">No changes recorded yet.</p>'; ?>
</div>

<dialog id="dlg-item">
  <form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id">
    <h3 data-text="title">Record an item</h3>
    <div class="form-grid">
      <div class="span-2"><label for="rv_type">Inventory item</label>
        <select id="rv_type" name="item_type_id" required>
          <option value="">Choose an item…</option>
          <?php foreach ($cats as $c): $its = array_filter($types, fn($t) => (int)$t['category_id'] === (int)$c['id']); if (!$its) continue; ?>
            <optgroup label="<?= e($c['name']) ?>"><?php foreach ($its as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></optgroup>
          <?php endforeach; ?>
        </select></div>
      <div><label for="rv_good">Good</label><input id="rv_good" name="good_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="rv_damaged">Damaged</label><input id="rv_damaged" name="damaged_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="rv_broken">Broken</label><input id="rv_broken" name="broken_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="rv_missing">Missing</label><input id="rv_missing" name="missing_qty" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label>Total quantity</label><input id="rv_total" value="0" disabled><small class="muted">Calculated automatically</small></div>
      <div><label for="rv_date">Inventory date</label><input id="rv_date" name="inventory_date" type="date" value="<?= date('Y-m-d') ?>" required></div>
      <div><label for="rv_by">Conducted by</label><input id="rv_by" name="conducted_by" maxlength="120" required></div>
      <div class="span-2"><label for="rv_remarks">Remarks <span class="muted">(required for damaged or broken items)</span></label><textarea id="rv_remarks" name="remarks" rows="3" maxlength="500"></textarea></div>
      <div class="span-2"><label for="rv_photo">Photo evidence <span class="muted">(optional)</span></label><input id="rv_photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp"><small class="muted">JPG, PNG or WebP up to <?= (int)(MAX_UPLOAD_BYTES / 1048576) ?> MB. New upload replaces the previous photo.</small></div>
    </div>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save record</button></div>
  </form>
</dialog>
<script>
  var rvForm = document.querySelector('#dlg-item form'), rvInputs = rvForm.querySelectorAll('[data-sum]');
  function sumItems() { var t = 0; rvInputs.forEach(function (i) { t += Math.max(0, parseInt(i.value, 10) || 0); }); document.getElementById('rv_total').value = t; }
  rvInputs.forEach(function (i) { i.addEventListener('input', sumItems); });
  document.querySelectorAll('[data-open="dlg-item"]').forEach(function (b) { b.addEventListener('click', function () { setTimeout(sumItems, 0); }); });
  sumItems();
</script>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
