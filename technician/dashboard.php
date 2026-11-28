<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
$u = require_login('technician');
$tid = technician_id_for($u);
$pageTitle = 'Dashboard'; $active = 'dashboard';
if (!$tid) { include __DIR__ . '/../includes/header.php'; echo '<div class="alert alert-error">Your login is not linked to a technician profile. Please ask an administrator.</div>'; include __DIR__ . '/../includes/footer.php'; exit; }
$st = array_fill_keys(STATUSES, 0);
foreach (q('SELECT status, COUNT(*) c FROM repair_requests WHERE technician_id = ? GROUP BY status', [$tid])->fetchAll() as $r) $st[$r['status']] = (int)$r['c'];
$total = array_sum($st); $activeN = $st['Approved'] + $st['Scheduled'] + $st['In Progress'];
$su = ['Confirmed' => 0, 'Rejected' => 0, 'Pending' => 0];
foreach (q('SELECT status, COUNT(*) c FROM status_updates WHERE technician_id = ? GROUP BY status', [$tid])->fetchAll() as $r) $su[$r['status']] = (int)$r['c'];
$week = last7('SELECT DATE(submitted_at) d, COUNT(*) c FROM status_updates WHERE submitted_at >= ? AND technician_id = ? GROUP BY DATE(submitted_at)', [$tid]);
$next = q("SELECT r.*, c.name AS category FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE r.technician_id = ? AND r.status IN ('Approved','Scheduled','In Progress') ORDER BY r.scheduled_date IS NULL, r.scheduled_date, FIELD(r.priority,'Urgent','High','Medium','Low') LIMIT 6", [$tid])->fetchAll();
$reviews = q("SELECT su.*, r.title FROM status_updates su JOIN repair_requests r ON r.id = su.request_id WHERE su.technician_id = ? AND su.status <> 'Pending' ORDER BY su.reviewed_at DESC LIMIT 5", [$tid])->fetchAll();
include __DIR__ . '/../includes/header.php'; ?>
<div class="stats">
  <?= stat_card('Assigned to me', $total, 'Jobs assigned', 'tool', 'technician/jobs.php?show=all') ?>
  <?= stat_card('Active jobs', $activeN, 'Needs attention', 'clock', 'technician/jobs.php') ?>
  <?= stat_card('Awaiting confirmation', $su['Pending'], 'Waiting for the admin', 'check', 'technician/jobs.php?show=waiting') ?>
  <?= stat_card('Completed', $st['Completed'], 'Completed successfully', 'check', 'technician/jobs.php?show=done') ?>
</div>
<div class="card duo">
  <?= glass_panel('Active jobs', $activeN, ['Approved' => $st['Approved'], 'Scheduled' => $st['Scheduled'], 'In progress' => $st['In Progress']], 'maroon', 'technician/jobs.php') ?>
  <?= glass_panel('My updates', array_sum($su), ['Confirmed' => $su['Confirmed'], 'Returned' => $su['Rejected'], 'Pending' => $su['Pending']], 'gold', 'technician/jobs.php?show=waiting') ?>
</div>
<div class="chart-grid">
  <?= weekly_chart('Updates sent this week', 'updates to the admin', $week) ?>
  <?= donut_card('My jobs overview', ['Active jobs' => [$activeN, '#8c1d20'], 'Completed' => [$st['Completed'], '#d4a72c'], 'Rejected' => [$st['Rejected'], '#dcbcb6']], 'Total jobs') ?>
</div>
<div class="grid-2 asym">
  <div class="card"><div class="tbl-head"><h3>Next jobs</h3><a href="<?= url('technician/jobs.php') ?>">View all</a></div><div class="table-wrap"><table>
    <thead><tr><th>#</th><th>Job</th><th>Issue</th><th>Priority</th><th>Status</th><th>Scheduled</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($next as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><span class="chip"><?= e(req_code($r['id'])) ?></span></td><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e($r['location']) ?></small></td><td><?= badge($r['priority']) ?></td><td><?= badge($r['status']) ?></td><td><?= e(fdate($r['scheduled_date'])) ?></td>
    <td><a class="btn btn-light btn-sm" href="<?= url('technician/job.php?id=' . $r['id']) ?>">Open</a></td></tr><?php endforeach;
    if (!$next) echo empty_row(7, 'No active jobs right now.'); ?></tbody></table></div>
    <div class="tbl-foot"><span>Showing <?= $next ? 1 : 0 ?> to <?= count($next) ?> of <?= $activeN ?> active jobs</span></div></div>
  <div class="card"><div class="card-head"><h3>Recent admin decisions</h3></div>
    <?php foreach ($reviews as $r): ?><a class="mini-note" href="<?= url('technician/job.php?id=' . $r['request_id']) ?>"><strong><?= e(req_code($r['request_id'])) ?> · <?= e($r['title']) ?> <?= badge($r['status']) ?></strong><span><?= e($r['proposed_status']) ?><?= $r['admin_remarks'] ? ' · ' . e($r['admin_remarks']) : '' ?></span></a><?php endforeach;
    if (!$reviews) echo '<p class="empty">Nothing reviewed yet.</p>'; ?></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
