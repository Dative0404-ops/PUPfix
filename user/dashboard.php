<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
$u = require_login('user');
$counts = array_fill_keys(STATUSES, 0);
foreach (q('SELECT status, COUNT(*) c FROM repair_requests WHERE user_id = ? GROUP BY status', [$u['id']])->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
$total = array_sum($counts);
$pendingN = $counts['Submitted'] + $counts['Under Review']; $approvedN = $counts['Approved'] + $counts['Scheduled']; $inprog = $counts['In Progress'];
$activeN = $pendingN + $approvedN + $inprog;
$week = last7('SELECT DATE(created_at) d, COUNT(*) c FROM repair_requests WHERE created_at >= ? AND user_id = ? GROUP BY DATE(created_at)', [$u['id']]);
$recent = q('SELECT r.*, c.name AS category FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 5', [$u['id']])->fetchAll();
$notes = q('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 5', [$u['id']])->fetchAll();
$next = q("SELECT * FROM appointments WHERE user_id = ? AND appt_date >= CURDATE() AND status IN " . ACTIVE_APPT . " ORDER BY appt_date, time_slot LIMIT 1", [$u['id']])->fetch();
$apptUp = (int)q("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND appt_date >= CURDATE() AND status IN " . ACTIVE_APPT, [$u['id']])->fetchColumn();
$apptPend = (int)q("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND appt_date >= CURDATE() AND status = 'Pending'", [$u['id']])->fetchColumn();
$unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']])->fetchColumn();
$pageTitle = 'Dashboard'; $active = 'dashboard';
include __DIR__ . '/../includes/header.php'; ?>
<div class="quick"><a class="btn btn-primary" href="<?= url('user/new_request.php') ?>"><?= icon('plus') ?> New repair request</a>
  <?php if ($next): ?><span class="chip-static">Next appointment: <?= e(fdate($next['appt_date'])) ?> at <?= e(slot_label($next['time_slot'])) ?> (<?= e($next['status']) ?>)</span><?php endif; ?></div>
<div class="stats">
  <?= stat_card('Total requests', $total, 'Requests logged', 'file', 'user/requests.php') ?>
  <?= stat_card('Pending', $pendingN, 'Submitted or under review', 'clock', 'user/requests.php') ?>
  <?= stat_card('Approved', $approvedN + $inprog, 'Approved, scheduled or in progress', 'check', 'user/requests.php') ?>
  <?= stat_card('Completed', $counts['Completed'], 'Completed successfully', 'check', 'user/requests.php?status=Completed') ?>
</div>
<div class="card duo">
  <?= glass_panel('Active requests', $activeN, ['Pending review' => $pendingN, 'Approved / scheduled' => $approvedN, 'In progress' => $inprog], 'maroon', 'user/requests.php') ?>
  <?= glass_panel('My appointments', $apptUp, ['Upcoming' => $apptUp, 'Awaiting approval' => $apptPend, 'Unread alerts' => $unread], 'gold', 'user/appointments.php') ?>
</div>
<div class="chart-grid">
  <?= weekly_chart('My requests this week', 'requests sent', $week) ?>
  <?= donut_card('Request status overview', ['Active requests' => [$activeN, '#8c1d20'], 'Completed' => [$counts['Completed'], '#d4a72c'], 'Rejected' => [$counts['Rejected'], '#dcbcb6']]) ?>
</div>
<div class="grid-2 asym">
  <div class="card"><div class="tbl-head"><h3>Recent requests</h3><a href="<?= url('user/requests.php') ?>">View all</a></div>
    <div class="table-wrap"><table><thead><tr><th>#</th><th>Request</th><th>Issue</th><th>Category</th><th>Status</th><th>Logged</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($recent as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><span class="chip"><?= e(req_code($r['id'])) ?></span></td><td><strong><?= e($r['title']) ?></strong></td><td><?= e($r['category']) ?></td><td><?= badge($r['status']) ?></td><td><?= e(fdate($r['created_at'])) ?></td>
      <td><a class="btn btn-light btn-sm" href="<?= url('user/track.php?id=' . $r['id']) ?>">Track</a></td></tr><?php endforeach;
    if (!$recent) echo empty_row(7, 'No requests yet. Use “New repair request” to send your first one.'); ?></tbody></table></div>
    <div class="tbl-foot"><span>Showing <?= $recent ? 1 : 0 ?> to <?= count($recent) ?> of <?= $total ?> entries</span></div></div>
  <div class="card"><div class="card-head"><h3>Notifications</h3><a href="<?= url('notifications.php') ?>">View all</a></div>
    <?php foreach ($notes as $n): ?><a class="mini-note <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= url('notifications.php?open=' . $n['id']) ?>"><strong><?= e($n['title']) ?></strong><span><?= e($n['message']) ?></span></a><?php endforeach;
    if (!$notes) echo '<p class="empty">No notifications yet.</p>'; ?></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
