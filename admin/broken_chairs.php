<?php

/** Broken chair identification: unique IDs, photo evidence, and verification (pending / verified / rejected). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
$me = require_login('admin');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);

    if ($act === 'report') {
        $tag      = trim($_POST['chair_tag'] ?? '');
        $building = trim($_POST['building'] ?? '');
        $room     = trim($_POST['room'] ?? '');
        $reason   = trim($_POST['reason'] ?? '');
        $date     = trim($_POST['reported_date'] ?? '');
        if ($building === '' || mb_strlen($building) > 120) $errors[] = 'Building name is required (up to 120 characters).';
        if ($room === '' || mb_strlen($room) > 120) $errors[] = 'Room number or name is required (up to 120 characters).';
        if ($reason === '') $errors[] = 'Explain why the chair is broken — this reason is required as evidence.';
        elseif (mb_strlen($reason) > 500) $errors[] = 'The reason can be up to 500 characters.';
        if (!ymd_valid($date)) $errors[] = 'Choose a valid date the chair was reported.';
        if (mb_strlen($tag) > 60) $errors[] = 'The chair ID / asset tag can be up to 60 characters.';
        if ($tag !== '' && !$errors && q('SELECT id FROM broken_chairs WHERE chair_tag = ?', [$tag])->fetch()) {
            $errors[] = 'A broken chair is already reported with that chair ID / asset tag. Duplicate reports are not allowed.';
        }
        $photo = null;
        if (!$errors) {
            [$photo, $imgErr] = store_single_image('photo');
            if ($imgErr) $errors[] = $imgErr;
        }
        if (!$errors) {
            $tmp = 'tmp-' . bin2hex(random_bytes(6));
            q('INSERT INTO broken_chairs (chair_code, chair_tag, building, room, reason, photo, reported_date, reported_by) VALUES (?,?,?,?,?,?,?,?)',
                [$tmp, $tag !== '' ? $tag : null, $building, $room, $reason, $photo, $date, $me['id']]);
            $newId = (int)db()->lastInsertId();
            q('UPDATE broken_chairs SET chair_code = ? WHERE id = ?', [chair_code($newId), $newId]); // unique Broken Chair ID
            flash('success', 'Broken chair reported as ' . chair_code($newId) . '. It is Pending Verification until confirmed.');
            redirect('admin/broken_chairs.php');
        }
    } elseif ($act === 'verify' || $act === 'reject') {
        $row = q('SELECT * FROM broken_chairs WHERE id = ?', [$id])->fetch();
        if (!$row) { flash('error', 'That report was not found.'); redirect('admin/broken_chairs.php'); }
        $remarks = trim($_POST['remarks'] ?? '');
        if (mb_strlen($remarks) > 500) { flash('error', 'Remarks can be up to 500 characters.'); redirect('admin/broken_chairs.php'); }
        if ($act === 'reject' && $remarks === '') { flash('error', 'Add a reason for rejecting this report.'); redirect('admin/broken_chairs.php'); }
        $status = $act === 'verify' ? 'Verified' : 'Rejected';
        q('UPDATE broken_chairs SET status = ?, remarks = ?, verified_by = ?, verified_at = ? WHERE id = ?',
            [$status, $remarks ?: null, $me['id'], date('Y-m-d H:i:s'), $id]);
        flash('success', $row['chair_code'] . ' marked as ' . $status . '.');
        redirect('admin/broken_chairs.php');
    } elseif ($act === 'delete') {
        $row = q('SELECT photo FROM broken_chairs WHERE id = ?', [$id])->fetch();
        if ($row) { q('DELETE FROM broken_chairs WHERE id = ?', [$id]); if ($row['photo']) @unlink(UPLOAD_DIR . basename($row['photo'])); }
        flash('success', 'Broken chair report deleted.');
        redirect('admin/broken_chairs.php');
    }
}

$qs       = trim($_GET['q'] ?? '');
$building = trim($_GET['building'] ?? '');
$room     = trim($_GET['room'] ?? '');
$status   = $_GET['status'] ?? '';
$from     = trim($_GET['from'] ?? '');
$to       = trim($_GET['to'] ?? '');
$sort     = $_GET['sort'] ?? 'date';
$dir      = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$per      = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;

$STATUSES_BC = ['Pending Verification', 'Verified', 'Rejected'];
$where = ['1=1']; $p = [];
if ($qs !== '') {
    $like = "%$qs%";
    $where[] = '(b.chair_code LIKE ? OR b.chair_tag LIKE ? OR b.building LIKE ? OR b.room LIKE ? OR b.reason LIKE ? OR b.remarks LIKE ?)';
    array_push($p, $like, $like, $like, $like, $like, $like);
}
if ($building !== '') { $where[] = 'b.building = ?'; $p[] = $building; }
if ($room !== '')     { $where[] = 'b.room LIKE ?';    $p[] = "%$room%"; }
if (in_array($status, $STATUSES_BC, true)) { $where[] = 'b.status = ?'; $p[] = $status; }
if ($from !== '' && ymd_valid($from)) { $where[] = 'b.reported_date >= ?'; $p[] = $from; }
if ($to   !== '' && ymd_valid($to))   { $where[] = 'b.reported_date <= ?'; $p[] = $to; }

$orders = ['date' => 'b.reported_date', 'room' => 'b.room', 'building' => 'b.building', 'code' => 'b.chair_code', 'status' => "FIELD(b.status,'Pending Verification','Verified','Rejected')"];
$orderCol = $orders[$sort] ?? $orders['date'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM broken_chairs b WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT b.*, u.full_name AS reporter, v.full_name AS verifier FROM broken_chairs b LEFT JOIN users u ON u.id = b.reported_by LEFT JOIN users v ON v.id = b.verified_by WHERE $w ORDER BY $orderCol $dir, b.id DESC LIMIT $per OFFSET $off", $p)->fetchAll();
$buildings = array_column(q('SELECT DISTINCT building FROM inventory_rooms UNION SELECT DISTINCT building FROM broken_chairs ORDER BY building')->fetchAll(), 'building');
$rooms     = array_column(q('SELECT DISTINCT room FROM inventory_rooms ORDER BY room')->fetchAll(), 'room');
$counts = ['Pending Verification' => 0, 'Verified' => 0, 'Rejected' => 0];
foreach (q('SELECT status, COUNT(*) c FROM broken_chairs GROUP BY status')->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
$bcTotal = array_sum($counts);
$pageTitle = 'Broken Chairs'; $active = 'inventory_mgmt'; $invTab = 'broken';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/inv_nav.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="alert alert-info">Only <strong>Verified</strong> broken chairs are counted as confirmed damage in the inventory. Every report needs a unique chair ID, a reason and a photo of the actual chair.</div>
<div class="stats">
  <?= stat_card('All reports', $bcTotal, 'Identified broken chairs', 'shield', 'admin/broken_chairs.php') ?>
  <?= stat_card('Pending verification', $counts['Pending Verification'], 'Waiting for a check', 'clock', 'admin/broken_chairs.php?status=' . urlencode('Pending Verification')) ?>
  <?= stat_card('Verified', $counts['Verified'], 'Confirmed broken', 'check', 'admin/broken_chairs.php?status=Verified') ?>
  <?= stat_card('Rejected', $counts['Rejected'], 'Did not pass the check', 'file', 'admin/broken_chairs.php?status=Rejected') ?>
</div>

<div class="toolbar">
  <div><h2 style="margin:0">Broken chair reports</h2><p class="muted" style="margin:.2rem 0 0">Each broken chair has its own ID, room, reason and photo evidence.</p></div>
  <button type="button" class="btn btn-primary" data-open="dlg-report">Report a broken chair</button>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search chair ID (BC-00001), room, building or reason">
  <select name="building"><option value="">All buildings</option><?php foreach ($buildings as $b): ?><option <?= $building === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
  <input type="search" name="room" value="<?= e($room) ?>" placeholder="Room">
  <select name="status"><option value="">Any verification</option><?php foreach ($STATUSES_BC as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
  <label class="inline">Reported from <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="inline">to <input type="date" name="to" value="<?= e($to) ?>"></label>
  <select name="sort"><?php foreach (['date' => 'Date reported', 'room' => 'Room', 'building' => 'Building', 'code' => 'Chair ID', 'status' => 'Verification'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= e($l) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option></select>
  <select name="per" onchange="this.form.submit()"><?php foreach ([10, 25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>

<div class="card"><div class="table-wrap"><table>
  <thead><tr>
    <th><?= sort_link('code', 'Chair ID', $sort, $dir) ?></th>
    <th><?= sort_link('room', 'Location', $sort, $dir) ?></th>
    <th>Reason</th>
    <th>Evidence</th>
    <th><?= sort_link('date', 'Reported', $sort, $dir) ?></th>
    <th><?= sort_link('status', 'Verification', $sort, $dir) ?></th>
    <th>Reported by</th>
    <th></th>
  </tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><span class="chip"><?= e($r['chair_code']) ?></span><?= $r['chair_tag'] ? '<br><small class="muted">Tag: ' . e($r['chair_tag']) . '</small>' : '' ?></td>
      <td><strong><?= e($r['room']) ?></strong><br><small class="muted"><?= e($r['building']) ?></small></td>
      <td><?= nl2br(e($r['reason'])) ?><?= $r['remarks'] ? '<br><small class="muted">Remarks: ' . e($r['remarks']) . '</small>' : '' ?></td>
      <td><a href="<?= url('chair_image.php?id=' . $r['id']) ?>" target="_blank" rel="noopener"><img src="<?= url('chair_image.php?id=' . $r['id']) ?>" alt="Broken chair <?= e($r['chair_code']) ?>" style="width:72px;height:56px;object-fit:cover;border-radius:8px;border:1px solid var(--line)"></a></td>
      <td><?= e(fdate($r['reported_date'])) ?></td>
      <td><?= badge($r['status']) ?><?= $r['verifier'] ? '<br><small class="muted">by ' . e($r['verifier']) . '<br>' . e(fdt($r['verified_at'])) . '</small>' : '' ?></td>
      <td><?= e($r['reporter'] ?: '—') ?></td>
      <td class="row-actions">
        <?php if ($r['status'] !== 'Verified'): ?><form method="post" data-confirm="Confirm this chair is really broken and count it as verified?"><?= csrf_field() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-primary btn-sm">Verify</button></form><?php endif; ?>
        <?php if ($r['status'] !== 'Rejected'): ?><button type="button" class="btn btn-light btn-sm" data-open="dlg-reject" data-id="<?= $r['id'] ?>" data-text="<?= e($r['chair_code']) ?>">Reject</button><?php endif; ?>
        <form method="post" data-confirm="Delete this report and its photo permanently?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-danger btn-sm">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; if (!$rows) echo empty_row(8, 'No broken chair reports match these filters.'); ?>
</tbody></table></div>
<div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'report') ?></span><span><?= $counts['Verified'] ?> verified · <?= $counts['Pending Verification'] ?> pending</span></div></div>
<?= pager($page, $pages) ?>

<dialog id="dlg-report">
  <form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="report">
    <h3>Report a broken chair</h3>
    <div class="form-grid">
      <div><label for="r_building">Building</label><input id="r_building" name="building" list="dl-bc-buildings" maxlength="120" required></div>
      <div><label for="r_room">Room number or name</label><input id="r_room" name="room" list="dl-bc-rooms" maxlength="120" required></div>
      <div><label for="r_tag">Chair ID / asset tag <span class="muted">(optional)</span></label><input id="r_tag" name="chair_tag" maxlength="60" placeholder="e.g. C-204-17"></div>
      <div><label for="r_date">Date reported</label><input id="r_date" name="reported_date" type="date" value="<?= date('Y-m-d') ?>" required></div>
      <div class="span-2"><label for="r_reason">Reason it is broken</label><textarea id="r_reason" name="reason" rows="3" maxlength="500" required placeholder="Describe the damage (e.g. broken backrest, missing leg)"></textarea></div>
      <div class="span-2"><label for="r_photo">Photo of the actual broken chair</label><input id="r_photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><small class="muted">JPG, PNG or WebP up to <?= (int)(MAX_UPLOAD_BYTES / 1048576) ?> MB.</small></div>
    </div>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-primary">Submit report</button></div>
  </form>
</dialog>
<dialog id="dlg-reject">
  <form method="post"><h3>Reject report <span class="chip" data-text="text"></span></h3>
    <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id">
    <label for="rj_remarks">Reason for rejection</label><textarea id="rj_remarks" name="remarks" rows="3" maxlength="500" required placeholder="Why is this report not accepted?"></textarea>
    <div class="form-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-danger">Reject report</button></div>
  </form>
</dialog>
<datalist id="dl-bc-buildings"><?php foreach ($buildings as $b): ?><option value="<?= e($b) ?>"><?php endforeach; ?></datalist>
<datalist id="dl-bc-rooms"><?php foreach ($rooms as $r): ?><option value="<?= e($r) ?>"><?php endforeach; ?></datalist>
<?php inv_nav_close(); include __DIR__ . '/../includes/footer.php';
