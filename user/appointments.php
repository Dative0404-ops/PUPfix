<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('user');
$errors = []; $old = ['appt_date' => '', 'time_slot' => '', 'details' => '', 'request_id' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'cancel') {
        $a = q('SELECT * FROM appointments WHERE id = ? AND user_id = ?', [(int)$_POST['id'], $u['id']])->fetch();
        if (!$a || !in_array($a['status'], ['Pending', 'Approved', 'Rescheduled'], true)) flash('error', 'This appointment cannot be cancelled.');
        elseif ($a['appt_date'] <= date('Y-m-d')) flash('error', 'Appointments can only be cancelled at least one day before the visit.');
        else {
            q("UPDATE appointments SET status = 'Cancelled' WHERE id = ?", [$a['id']]);
            notify_admins('Appointment cancelled', $u['full_name'] . ' cancelled the appointment on ' . fdate($a['appt_date']) . ' at ' . slot_label($a['time_slot']) . '.', 'admin/appointments.php');
            flash('success', 'Appointment cancelled.');
        }
        redirect('user/appointments.php');
    }
    foreach ($old as $k => $_) $old[$k] = trim($_POST[$k] ?? '');
    if (!valid_appt_date($old['appt_date'], 1)) $errors[] = 'Choose a weekday between tomorrow and 60 days from now.';
    if (!in_array($old['time_slot'], SLOTS, true)) $errors[] = 'Choose a time slot.';
    if (mb_strlen($old['details']) < 5 || mb_strlen($old['details']) > 500) $errors[] = 'Appointment details must be 5 to 500 characters.';
    $reqId = null;
    if ($old['request_id'] !== '') {
        $reqId = (int)q('SELECT id FROM repair_requests WHERE id = ? AND user_id = ?', [(int)$old['request_id'], $u['id']])->fetchColumn() ?: null;
        if (!$reqId) $errors[] = 'Choose one of your own requests or leave it blank.';
    }
    if (!$errors) {
        db()->beginTransaction();
        $taken = (int)q('SELECT COUNT(*) FROM appointments WHERE appt_date = ? AND time_slot = ? AND status IN ' . ACTIVE_APPT . ' FOR UPDATE', [$old['appt_date'], $old['time_slot']])->fetchColumn();
        if ($taken) { db()->rollBack(); $errors[] = 'That time slot was just taken. Please pick another one.'; }
        else {
            q('INSERT INTO appointments (user_id, request_id, appt_date, time_slot, details) VALUES (?,?,?,?,?)', [$u['id'], $reqId, $old['appt_date'], $old['time_slot'], $old['details']]);
            db()->commit();
            notify((int)$u['id'], 'Appointment requested', 'Your request for ' . fdate($old['appt_date']) . ' at ' . slot_label($old['time_slot']) . ' is waiting for approval.', 'user/appointments.php');
            notify_admins('New appointment request', $u['full_name'] . ' asked for ' . fdate($old['appt_date']) . ' at ' . slot_label($old['time_slot']) . '.', 'admin/appointments.php');
            flash('success', 'Appointment requested. You will be notified once it is reviewed.');
            redirect('user/appointments.php');
        }
    }
}
$upcoming = q("SELECT a.*, r.title AS req_title FROM appointments a LEFT JOIN repair_requests r ON r.id = a.request_id WHERE a.user_id = ? AND a.appt_date >= CURDATE() AND a.status IN " . ACTIVE_APPT . " ORDER BY a.appt_date, a.time_slot", [$u['id']])->fetchAll();
$past = q("SELECT a.* FROM appointments a WHERE a.user_id = ? AND NOT (a.appt_date >= CURDATE() AND a.status IN " . ACTIVE_APPT . ") ORDER BY a.appt_date DESC, a.time_slot DESC LIMIT 15", [$u['id']])->fetchAll();
$mine = q("SELECT id, title FROM repair_requests WHERE user_id = ? AND status NOT IN ('Completed','Rejected') ORDER BY id DESC", [$u['id']])->fetchAll();
$pageTitle = 'Appointments'; $active = 'appointments';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<div class="grid-2">
  <form method="post" class="card" novalidate>
    <div class="card-head"><h3>Book an appointment</h3></div><?= csrf_field() ?>
    <label for="appt_date">Date (weekdays only)</label>
    <input type="date" id="appt_date" name="appt_date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= e($old['appt_date']) ?>" data-slots-for="time_slot" required>
    <label for="time_slot">Time slot</label>
    <select id="time_slot" name="time_slot" data-selected="<?= e($old['time_slot']) ?>" required><option value="">Choose a date first</option></select>
    <label for="request_id">Related request (optional)</label>
    <select id="request_id" name="request_id"><option value="">None</option><?php foreach ($mine as $m): ?><option value="<?= $m['id'] ?>" <?= (string)$old['request_id'] === (string)$m['id'] ? 'selected' : '' ?>><?= e(req_code($m['id']) . ' – ' . $m['title']) ?></option><?php endforeach; ?></select>
    <label for="details">Appointment details</label>
    <textarea id="details" name="details" rows="3" maxlength="500" placeholder="What should the technician look at?" required><?= e($old['details']) ?></textarea>
    <button class="btn btn-primary btn-block">Request appointment</button>
  </form>
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Upcoming</h3></div>
      <?php foreach ($upcoming as $a): ?>
        <div class="appt"><div><strong><?= e(fdate($a['appt_date'])) ?> · <?= e(slot_label($a['time_slot'])) ?></strong> <?= badge($a['status']) ?>
          <p><?= e($a['details']) ?><?= $a['req_title'] ? ' <small class="muted">(' . e($a['req_title']) . ')</small>' : '' ?></p>
          <?php if ($a['admin_remarks']): ?><small class="muted">Admin: <?= e($a['admin_remarks']) ?></small><?php endif; ?></div>
          <?php if ($a['appt_date'] > date('Y-m-d')): ?><form method="post" data-confirm="Cancel this appointment?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-danger btn-sm">Cancel</button></form><?php endif; ?></div>
      <?php endforeach; if (!$upcoming) echo '<p class="empty">No upcoming appointments.</p>'; ?>
    </div>
    <div class="card"><div class="card-head"><h3>History</h3></div>
      <?php foreach ($past as $a): ?><div class="appt"><div><strong><?= e(fdate($a['appt_date'])) ?> · <?= e(slot_label($a['time_slot'])) ?></strong> <?= badge($a['status']) ?><p><?= e($a['details']) ?></p></div></div><?php endforeach;
      if (!$past) echo '<p class="empty">Nothing here yet.</p>'; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
