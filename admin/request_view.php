<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
$id = (int)($_GET['id'] ?? 0);
$r = q('SELECT r.*, c.name AS category, us.full_name, us.email, us.phone FROM repair_requests r JOIN categories c ON c.id = r.category_id JOIN users us ON us.id = r.user_id WHERE r.id = ?', [$id])->fetch();
if (!$r) { flash('error', 'Request not found.'); redirect('admin/requests.php'); }
$techs = q('SELECT id, full_name, specialty FROM technicians WHERE is_active = 1 OR id = ? ORDER BY full_name', [(int)$r['technician_id']])->fetchAll();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (isset($_POST['review'])) {
        $err = review_status_update((int)($_POST['update_id'] ?? 0), $_POST['review'] === 'confirm', trim($_POST['review_remarks'] ?? ''), $u);
        flash($err ? 'error' : 'success', $err ?: ($_POST['review'] === 'confirm' ? 'Update confirmed and applied. The requester was notified.' : 'Update returned to the repairman.'));
        redirect('admin/request_view.php?id=' . $id);
    }
    $status = $_POST['quick'] ?? $_POST['status'] ?? '';
    $remarks = trim($_POST['remarks'] ?? '');
    $tech = (int)($_POST['technician_id'] ?? 0) ?: null;
    $sched = trim($_POST['scheduled_date'] ?? '') ?: null;
    if (!in_array($status, STATUSES, true)) $errors[] = 'Choose a valid status.';
    if ($tech && !in_array($tech, array_column($techs, 'id'), true)) $errors[] = 'Choose a valid technician.';
    if ($sched !== null) { $d = DateTime::createFromFormat('Y-m-d', $sched); if (!$d || $d->format('Y-m-d') !== $sched) $errors[] = 'Enter a valid scheduled date.'; }
    if ($status === 'Scheduled' && $sched === null) $errors[] = 'Set the scheduled repair date before marking the request as Scheduled.';
    if ($status === 'Rejected' && $remarks === '') $errors[] = 'Add remarks explaining why the request is rejected.';
    if (mb_strlen($remarks) > 1000) $errors[] = 'Remarks can be up to 1000 characters.';
    if (!$errors) {
        $changed = $status !== $r['status'];
        q('UPDATE repair_requests SET status = ?, technician_id = ?, scheduled_date = ?, admin_remarks = ? WHERE id = ?', [$status, $tech, $sched, $remarks !== '' ? $remarks : $r['admin_remarks'], $id]);
        $techChanged = $tech !== ($r['technician_id'] ? (int)$r['technician_id'] : null);
        if ($techChanged && $tech && ($tu = q('SELECT user_id FROM technicians WHERE id = ?', [$tech])->fetchColumn())) notify((int)$tu, 'New job assigned', req_code($id) . ' "' . $r['title'] . '" was assigned to you.', 'technician/job.php?id=' . $id);
        if ($changed || $remarks !== '' || $techChanged) {
            $note = $remarks !== '' ? $remarks : ($changed ? '' : 'Technician assignment updated.');
            if ($sched && $status === 'Scheduled') $note = trim('Repair scheduled for ' . fdate($sched) . '. ' . $note);
            add_history($id, $status, $note, (int)$u['id']);
        }
        if ($changed) {
            $code = req_code($id); $link = 'user/track.php?id=' . $id;
            $msgs = [
                'Under Review' => ['Request under review', "$code is now being reviewed."],
                'Approved' => ['Request approved', "$code was approved."],
                'Scheduled' => ['Repair scheduled', "$code is scheduled for " . fdate($sched) . '.'],
                'In Progress' => ['Repair in progress', "Work on $code has started."],
                'Completed' => ['Repair completed', "$code has been completed."],
                'Rejected' => ['Request rejected', "$code was rejected. Open it to see the remarks."],
                'Submitted' => ['Request updated', "$code was moved back to Submitted."],
            ];
            notify((int)$r['user_id'], $msgs[$status][0], $msgs[$status][1], $link);
        }
        flash('success', 'Request updated.');
        redirect('admin/request_view.php?id=' . $id);
    }
}
$imgs = q('SELECT id FROM request_images WHERE request_id = ?', [$id])->fetchAll();
$pendingUpd = q("SELECT su.*, t.full_name AS tech_name FROM status_updates su JOIN technicians t ON t.id = su.technician_id WHERE su.request_id = ? AND su.status = 'Pending' ORDER BY su.id DESC LIMIT 1", [$id])->fetch();
$pageTitle = req_code($id); $active = 'requests';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="card"><div class="card-head"><div><h2><?= e($r['title']) ?></h2><small class="muted">By <a href="<?= url('admin/user_view.php?id=' . $r['user_id']) ?>"><?= e($r['full_name']) ?></a> · <?= e(fdt($r['created_at'])) ?></small></div><?= badge($r['status']) ?></div><?= stepper($r['status']) ?></div>
<?php if ($pendingUpd): ?>
<form method="post" class="card" style="border-color:var(--brand)" novalidate><?= csrf_field() ?><input type="hidden" name="update_id" value="<?= $pendingUpd['id'] ?>">
  <div class="card-head"><div><h3>Repairman update awaiting your confirmation</h3><small class="muted"><?= e($pendingUpd['tech_name']) ?> · <?= e(fdt($pendingUpd['submitted_at'])) ?></small></div><?= badge($pendingUpd['proposed_status']) ?></div>
  <p><?= $pendingUpd['note'] ? nl2br(e($pendingUpd['note'])) : '<span class="muted">No note.</span>' ?></p>
  <label for="review_remarks">Remarks (required when returning)</label><textarea id="review_remarks" name="review_remarks" rows="2" maxlength="500"></textarea>
  <div class="form-actions wrap"><button class="btn btn-primary" name="review" value="confirm">Confirm and apply</button><button class="btn btn-danger" name="review" value="return">Return to repairman</button></div>
  <small class="muted">Confirming sets the request to <?= e($pendingUpd['proposed_status']) ?> and notifies the requester.</small></form>
<?php endif; ?>
<div class="grid-2">
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Details</h3></div><dl class="details">
      <dt>Category</dt><dd><?= e($r['category']) ?></dd><dt>Priority</dt><dd><?= badge($r['priority']) ?></dd><dt>Location</dt><dd><?= e($r['location']) ?></dd>
      <dt>Preferred date</dt><dd><?= e(fdate($r['preferred_date'])) ?></dd><dt>Scheduled</dt><dd><?= e(fdate($r['scheduled_date'])) ?></dd>
      <dt>Contact</dt><dd><?= e($r['email']) ?><?= $r['phone'] ? ' · ' . e($r['phone']) : '' ?></dd>
      <dt>Description</dt><dd><?= nl2br(e($r['description'])) ?></dd>
      <?php if ($r['additional_notes']): ?><dt>Notes</dt><dd><?= nl2br(e($r['additional_notes'])) ?></dd><?php endif; ?></dl>
      <?php if ($imgs): ?><div class="thumbs"><?php foreach ($imgs as $i): ?><a href="<?= url('image.php?id=' . $i['id']) ?>" target="_blank" rel="noopener"><img src="<?= url('image.php?id=' . $i['id']) ?>" alt="Uploaded photo" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?></div>
    <form method="post" class="card" novalidate><?= csrf_field() ?><div class="card-head"><h3>Update request</h3></div>
      <label for="status">Status</label><select id="status" name="status"><?php foreach (STATUSES as $s): ?><option <?= $r['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
      <label for="technician_id">Assigned technician</label><select id="technician_id" name="technician_id"><option value="">Unassigned</option><?php foreach ($techs as $t): ?><option value="<?= $t['id'] ?>" <?= (int)$r['technician_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['full_name'] . ($t['specialty'] ? ' – ' . $t['specialty'] : '')) ?></option><?php endforeach; ?></select>
      <label for="scheduled_date">Scheduled repair date</label><input type="date" id="scheduled_date" name="scheduled_date" value="<?= e($r['scheduled_date']) ?>">
      <label for="remarks">Remarks for the requester</label><textarea id="remarks" name="remarks" rows="3" maxlength="1000"></textarea>
      <div class="form-actions wrap"><button class="btn btn-primary">Save update</button>
        <button class="btn btn-light" name="quick" value="Approved">Approve</button>
        <button class="btn btn-light" name="quick" value="Completed">Mark completed</button>
        <button class="btn btn-danger" name="quick" value="Rejected">Reject</button></div>
      <small class="muted">Reject needs remarks. Scheduled needs a date. The requester is notified when the status changes.</small></form>
  </div>
  <div class="card"><div class="card-head"><h3>Status history</h3></div><?= render_timeline(history_for($id)) ?></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
