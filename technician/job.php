<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('technician');
$tid = technician_id_for($u);
$id = (int)($_GET['id'] ?? 0);
$r = $tid ? q('SELECT r.*, c.name AS category, us.full_name AS requester, us.phone AS requester_phone FROM repair_requests r JOIN categories c ON c.id = r.category_id JOIN users us ON us.id = r.user_id WHERE r.id = ? AND r.technician_id = ?', [$id, $tid])->fetch() : false;
if (!$r) { flash('error', 'That job was not found or is not assigned to you.'); redirect('technician/jobs.php'); }
$pending = q("SELECT * FROM status_updates WHERE request_id = ? AND status = 'Pending' LIMIT 1", [$id])->fetch();
$canReport = in_array($r['status'], ['Approved', 'Scheduled', 'In Progress'], true) && !$pending;
$errors = []; $old = ['proposed_status' => 'In Progress', 'note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = ['proposed_status' => $_POST['proposed_status'] ?? '', 'note' => trim($_POST['note'] ?? '')];
    if (!$canReport) $errors[] = 'You cannot send an update for this job right now.';
    if (!in_array($old['proposed_status'], ['In Progress', 'Completed'], true)) $errors[] = 'Choose In Progress or Completed.';
    if (mb_strlen($old['note']) > 1000) $errors[] = 'The note can be up to 1000 characters.';
    if (($old['proposed_status'] === 'Completed' || $old['proposed_status'] === $r['status']) && mb_strlen($old['note']) < 5) $errors[] = 'Add a short note about what was done (at least 5 characters).';
    if (!$errors) {
        q('INSERT INTO status_updates (request_id, technician_id, proposed_status, note, submitted_at) VALUES (?,?,?,?,?)', [$id, $tid, $old['proposed_status'], $old['note'] ?: null, date('Y-m-d H:i:s')]);
        notify_admins('Repairman update to confirm', $u['full_name'] . ' reported ' . req_code($id) . ' as ' . $old['proposed_status'] . '.', 'admin/request_view.php?id=' . $id);
        flash('success', 'Update sent. It will be applied once the admin confirms it.');
        redirect('technician/job.php?id=' . $id);
    }
}
$imgs = q('SELECT id FROM request_images WHERE request_id = ?', [$id])->fetchAll();
$mine = q('SELECT * FROM status_updates WHERE request_id = ? AND technician_id = ? ORDER BY id DESC LIMIT 8', [$id, $tid])->fetchAll();
$pageTitle = req_code($id); $active = 'jobs';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="card"><div class="card-head"><div><h2><?= e($r['title']) ?></h2><small class="muted">Priority <?= e($r['priority']) ?> · reported <?= e(fdt($r['created_at'])) ?></small></div><?= badge($r['status']) ?></div><?= stepper($r['status']) ?></div>
<div class="grid-2">
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Job details</h3></div><dl class="details">
      <dt>Location</dt><dd><?= e($r['location']) ?></dd><dt>Category</dt><dd><?= e($r['category']) ?></dd><dt>Scheduled</dt><dd><?= e(fdate($r['scheduled_date'])) ?></dd>
      <dt>Requested by</dt><dd><?= e($r['requester']) ?><?= $r['requester_phone'] ? ' · ' . e($r['requester_phone']) : '' ?></dd>
      <dt>Problem</dt><dd><?= nl2br(e($r['description'])) ?></dd>
      <?php if ($r['additional_notes']): ?><dt>Notes</dt><dd><?= nl2br(e($r['additional_notes'])) ?></dd><?php endif; ?>
      <?php if ($r['admin_remarks']): ?><dt>Admin remarks</dt><dd><?= nl2br(e($r['admin_remarks'])) ?></dd><?php endif; ?></dl>
      <?php if ($imgs): ?><div class="thumbs"><?php foreach ($imgs as $i): ?><a href="<?= url('image.php?id=' . $i['id']) ?>" target="_blank" rel="noopener"><img src="<?= url('image.php?id=' . $i['id']) ?>" alt="Photo of the problem" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?></div>
    <div class="card"><div class="card-head"><h3>Report progress</h3></div>
    <?php if ($pending): ?><div class="alert alert-info">Your update (<strong><?= e($pending['proposed_status']) ?></strong>, sent <?= e(fdt($pending['submitted_at'])) ?>) is waiting for the admin to confirm it.</div>
    <?php elseif (!$canReport): ?><p class="muted">This job is <?= e($r['status']) ?>, so no further updates can be sent.</p>
    <?php else: ?>
      <form method="post" novalidate><?= csrf_field() ?>
        <label for="proposed_status">New status</label><select id="proposed_status" name="proposed_status"><?php foreach (['In Progress', 'Completed'] as $s): ?><option <?= $old['proposed_status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
        <label for="note">Note (required for Completed)</label><textarea id="note" name="note" rows="4" maxlength="1000" placeholder="What did you do, what is left, parts needed..."><?= e($old['note']) ?></textarea>
        <button class="btn btn-primary btn-block">Send to admin for confirmation</button>
        <small class="muted">The requester only sees the new status after the admin confirms.</small></form>
    <?php endif; ?></div>
    <?php if ($mine): ?><div class="card"><div class="card-head"><h3>My updates on this job</h3></div>
      <?php foreach ($mine as $s): ?><div class="mini-note"><strong><?= e($s['proposed_status']) ?> <?= badge($s['status']) ?></strong><span><?= e(fdt($s['submitted_at'])) ?><?= $s['note'] ? ' · ' . e($s['note']) : '' ?><?= $s['admin_remarks'] ? ' · Admin: ' . e($s['admin_remarks']) : '' ?></span></div><?php endforeach; ?></div><?php endif; ?>
  </div>
  <div class="card"><div class="card-head"><h3>Status history</h3></div><?= render_timeline(history_for($id)) ?></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
