<?php
/** Room-by-room chair inventory: search, filter, sort, paginate and record counts per room. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
$me = require_login('admin');
$errors = [];
$COND = ['good' => 'good_chairs', 'damaged' => 'damaged_chairs', 'broken' => 'broken_chairs'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($act === 'add' || $act === 'edit') {
        $building = trim($_POST['building'] ?? '');
        $room     = trim($_POST['room'] ?? '');
        $good     = max(0, (int)($_POST['good_chairs'] ?? 0));
        $damaged  = max(0, (int)($_POST['damaged_chairs'] ?? 0));
        $broken   = max(0, (int)($_POST['broken_chairs'] ?? 0));
        $date     = trim($_POST['inventory_date'] ?? '');
        $by       = trim($_POST['conducted_by'] ?? '');
        $remarks  = trim($_POST['remarks'] ?? '');
        if ($building === '' || mb_strlen($building) > 120) $errors[] = 'Building name is required (up to 120 characters).';
        if ($room === '' || mb_strlen($room) > 120) $errors[] = 'Room number or name is required (up to 120 characters).';
        if (!ymd_valid($date)) $errors[] = 'Choose a valid inventory date.';
        if ($by === '' || mb_strlen($by) > 120) $errors[] = 'The person who conducted the inventory is required.';
        if (mb_strlen($remarks) > 500) $errors[] = 'Remarks can be up to 500 characters.';
        if ($good + $damaged + $broken <= 0) $errors[] = 'Enter at least one chair across the condition counts.';
        if (!$errors && q('SELECT id FROM inventory_rooms WHERE building = ? AND room = ? AND id <> ?', [$building, $room, $id])->fetch()) {
            $errors[] = 'An inventory record for that room already exists. Edit the existing record instead.';
        }
        if (!$errors) {
            $total = $good + $damaged + $broken; // Total Chairs = Good + Damaged + Broken
            if ($act === 'add') {
                q('INSERT INTO inventory_rooms (building, room, good_chairs, damaged_chairs, broken_chairs, total_chairs, inventory_date, conducted_by, remarks, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$building, $room, $good, $damaged, $broken, $total, $date, $by, $remarks ?: null, $me['id']]);
                flash('success', 'Inventory record added for ' . $room . '.');
            } else {
                q('UPDATE inventory_rooms SET building=?, room=?, good_chairs=?, damaged_chairs=?, broken_chairs=?, total_chairs=?, inventory_date=?, conducted_by=?, remarks=? WHERE id=?',
                    [$building, $room, $good, $damaged, $broken, $total, $date, $by, $remarks ?: null, $id]);
                flash('success', 'Inventory record updated.');
            }
            redirect('admin/inventory.php');
        }
    } elseif ($act === 'delete') {
        q('DELETE FROM inventory_rooms WHERE id = ?', [$id]);
        flash('success', 'Inventory record deleted.');
        redirect('admin/inventory.php');
    }
}

$qs        = trim($_GET['q'] ?? '');
$building  = trim($_GET['building'] ?? '');
$room      = trim($_GET['room'] ?? '');
$condition = $_GET['condition'] ?? '';
$status    = $_GET['status'] ?? '';
$dateF     = trim($_GET['date'] ?? '');
$sort      = $_GET['sort'] ?? 'room';
$dir       = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
$per       = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;

$where = ['1=1']; $p = [];
if ($qs !== '') {
    $like = "%$qs%";
    $where[] = '(r.building LIKE ? OR r.room LIKE ? OR r.conducted_by LIKE ? OR r.remarks LIKE ?
        OR EXISTS (SELECT 1 FROM broken_chairs b WHERE b.building = r.building AND b.room = r.room AND (b.chair_code LIKE ? OR b.chair_tag LIKE ?)))';
    array_push($p, $like, $like, $like, $like, $like, $like);
    foreach ($COND as $kw => $col) if (stripos($qs, $kw) !== false) $where[] = "r.$col > 0"; // "good", "damaged", "broken"
}
if ($building !== '') { $where[] = 'r.building = ?'; $p[] = $building; }
if ($room !== '')     { $where[] = 'r.room LIKE ?';    $p[] = "%$room%"; }
if (isset($COND[$condition])) $where[] = 'r.' . $COND[$condition] . ' > 0';
if ($status === 'pending')  $where[] = "EXISTS (SELECT 1 FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Pending Verification')";
elseif ($status === 'verified') $where[] = "EXISTS (SELECT 1 FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Verified')";
elseif ($status === 'rejected') $where[] = "EXISTS (SELECT 1 FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Rejected')";
elseif ($status === 'clear')    $where[] = "NOT EXISTS (SELECT 1 FROM broken_chairs b WHERE b.building = r.building AND b.room = r.room AND b.status IN ('Pending Verification','Rejected'))";
if ($dateF !== '' && ymd_valid($dateF)) { $where[] = 'r.inventory_date = ?'; $p[] = $dateF; }

$orders = ['room' => 'r.room', 'building' => 'r.building', 'total' => 'r.total_chairs', 'good' => 'r.good_chairs',
    'damaged' => 'r.damaged_chairs', 'broken' => 'r.broken_chairs', 'date' => 'r.inventory_date'];
$orderCol = $orders[$sort] ?? $orders['room'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM inventory_rooms r WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT r.*,
        (SELECT COUNT(*) FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Verified') AS verified_broken,
        (SELECT COUNT(*) FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Pending Verification') AS pending_broken,
        (SELECT COUNT(*) FROM broken_chairs b WHERE b.building=r.building AND b.room=r.room AND b.status='Rejected') AS rejected_broken,
        u.full_name AS added_by
    FROM inventory_rooms r LEFT JOIN users u ON u.id = r.created_by
    WHERE $w ORDER BY $orderCol $dir, r.room LIMIT $per OFFSET $off", $p)->fetchAll();
$buildings = array_column(q('SELECT DISTINCT building FROM inventory_rooms ORDER BY building')->fetchAll(), 'building');
$rooms     = array_column(q('SELECT DISTINCT room FROM inventory_rooms ORDER BY room')->fetchAll(), 'room');
$sum = q('SELECT COUNT(*) rooms, COALESCE(SUM(total_chairs),0) chairs, COALESCE(SUM(good_chairs),0) good, COALESCE(SUM(damaged_chairs),0) damaged, COALESCE(SUM(broken_chairs),0) broken FROM inventory_rooms')->fetch();
$sortOpts = ['room' => 'Room number', 'building' => 'Building', 'total' => 'Total chairs', 'good' => 'Good chairs',
    'damaged' => 'Damaged chairs', 'broken' => 'Broken chairs', 'date' => 'Date recorded'];
$sortLink = fn(string $key, string $label): string => sort_link($key, $label, $sort, $dir);
$pageTitle = 'Chair Inventory'; $active = 'inventory_mgmt'; $invTab = 'chairs';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="stats">
  <?= stat_card('Rooms inventoried', $sum['rooms'], 'Rooms with a record', 'grid', 'admin/inventory.php') ?>
  <?= stat_card('Total chairs', $sum['chairs'], 'Good + damaged + broken', 'chair', 'admin/inventory.php?sort=total&dir=desc') ?>
  <?= stat_card('Broken chairs', $sum['broken'], 'Declared in room counts', 'shield', 'admin/broken_chairs.php') ?>
  <?= stat_card('Damaged chairs', $sum['damaged'], 'Needs repair soon', 'tool', 'admin/inventory.php?condition=damaged') ?>
</div>

<div class="toolbar">
  <div><h2 style="margin:0">Room chair inventory</h2><p class="muted" style="margin:.2rem 0 0">Total chairs are calculated automatically: Good + Damaged + Broken.</p></div>
  <button type="button" class="btn btn-primary" data-open="dlg-inv">Record a room</button>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search room, building, chair ID or condition (Good, Damaged, Broken)">
  <select name="building"><option value="">All buildings</option><?php foreach ($buildings as $b): ?><option <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <input type="search" name="room" value="<?= e($room) ?>" placeholder="Room">
  <select name="condition"><option value="">Any condition</option><option value="good" <?= $condition === 'good' ? 'selected' : '' ?>>Good condition</option><option value="damaged" <?= $condition === 'damaged' ? 'selected' : '' ?>>Damaged</option><option value="broken" <?= $condition === 'broken' ? 'selected' : '' ?>>Broken</option></select>
  <select name="status"><option value="">Any status</option><option value="clear" <?= $status === 'clear' ? 'selected' : '' ?>>Clear (no issues)</option><option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending verification</option><option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified broken</option><option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected report</option></select>
  <label class="inline">Inventory date <input type="date" name="date" value="<?= e($dateF) ?>"></label>
  <select name="sort"><?php foreach ($sortOpts as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($l) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
  <select name="per" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr>
    <th><?= $sortLink('building', 'Building') ?></th>
    <th><?= $sortLink('room', 'Room') ?></th>
    <th><?= $sortLink('total', 'Total') ?></th>
    <th><?= $sortLink('good', 'Good') ?></th>
    <th><?= $sortLink('damaged', 'Damaged') ?></th>
    <th><?= $sortLink('broken', 'Broken') ?></th>
    <th>Verified broken</th>
    <th>Status</th>
    <th><?= $sortLink('date', 'Date recorded') ?></th>
    <th>Conducted by</th>
    <th></th>
  </tr></thead><tbody>
  <?php foreach ($rows as $r):
    if ($r['pending_broken'] > 0) $st = badge('Pending Verification');
    elseif ($r['rejected_broken'] > 0) $st = badge('Rejected');
    elseif ($r['verified_broken'] > 0) $st = badge('Verified');
    else $st = badge('Active');
    $rowdata = 'data-id="' . $r['id'] . '" data-building="' . e($r['building']) . '" data-room="' . e($r['room']) . '" data-good_chairs="' . $r['good_chairs'] . '" data-damaged_chairs="' . $r['damaged_chairs'] . '" data-broken_chairs="' . $r['broken_chairs'] . '" data-inventory_date="' . e($r['inventory_date']) . '" data-conducted_by="' . e($r['conducted_by']) . '" data-remarks="' . e((string)$r['remarks']) . '" data-title="Edit record"'; ?>
    <tr>
      <td><?= e($r['building']) ?></td>
      <td><strong><?= e($r['room']) ?></strong></td>
      <td><strong><?= (int)$r['total_chairs'] ?></strong></td>
      <td><?= (int)$r['good_chairs'] ?></td>
      <td><?= (int)$r['damaged_chairs'] ?></td>
      <td><?= (int)$r['broken_chairs'] ?></td>
      <td><?= (int)$r['verified_broken'] ?> <small class="muted">confirmed</small></td>
      <td><?= $st ?></td>
      <td><?= e(fdate($r['inventory_date'])) ?></td>
      <td><?= e($r['conducted_by']) ?><br><small class="muted">by <?= e($r['added_by'] ?: '—') ?></small></td>
      <td class="row-actions">
        <button type="button" class="btn btn-light btn-sm" data-open="dlg-inv" data-action="edit" <?= $rowdata ?>>Edit</button>
        <a class="btn btn-light btn-sm" href="<?= url('admin/broken_chairs.php?room=' . urlencode($r['room']) . '&building=' . urlencode($r['building'])) ?>">Broken chairs</a>
        <form method="post" data-confirm="Delete the inventory record for <?= e($r['room']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; if (!$rows) echo empty_row(11, 'No room inventory records match these filters.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span>Showing <?= $total ? $off + 1 : 0 ?> to <?= $off + count($rows) ?> of <?= $total ?> record<?= $total === 1 ? '' : 's' ?></span><span><?= $sum['chairs'] ?> chairs across <?= (int)$sum['rooms'] ?> rooms</span></div></div>
<?= pager($page, $pages) ?>

<dialog id="dlg-inv">
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id">
    <h3 data-text="title">Record a room</h3>
    <div class="form-grid">
      <div><label for="i_building">Building</label><input id="i_building" name="building" list="dl-buildings" maxlength="120" required></div>
      <div><label for="i_room">Room number or name</label><input id="i_room" name="room" list="dl-rooms" maxlength="120" required></div>
      <div><label for="i_good">Good chairs</label><input id="i_good" name="good_chairs" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="i_damaged">Damaged chairs</label><input id="i_damaged" name="damaged_chairs" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label for="i_broken">Broken chairs</label><input id="i_broken" name="broken_chairs" type="number" min="0" step="1" value="0" data-sum required></div>
      <div><label>Total chairs</label><input id="i_total" value="0" disabled><small class="muted">Calculated automatically</small></div>
      <div><label for="i_date">Date of inventory</label><input id="i_date" name="inventory_date" type="date" value="<?= date('Y-m-d') ?>" required></div>
      <div><label for="i_by">Conducted by</label><input id="i_by" name="conducted_by" maxlength="120" required></div>
      <div class="span-2"><label for="i_remarks">Remarks</label><textarea id="i_remarks" name="remarks" rows="3" maxlength="500"></textarea></div>
    </div>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Save record</button></div>
  </form>
</dialog>
<datalist id="dl-buildings"><?php foreach ($buildings as $b): ?><option value="<?= e($b) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-rooms"><?php foreach ($rooms as $r): ?><option value="<?= e($r) ?>"><?php endforeach; ?></datalist>
<script>
  var invForm = document.querySelector('#dlg-inv form'), invInputs = invForm.querySelectorAll('[data-sum]');
  function sumChairs() { var t = 0; invInputs.forEach(function (i) { t += Math.max(0, parseInt(i.value, 10) || 0); }); document.getElementById('i_total').value = t; }
  invInputs.forEach(function (i) { i.addEventListener('input', sumChairs); }); sumChairs();
</script>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
