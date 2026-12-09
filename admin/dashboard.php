<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/widgets.php';
require_once __DIR__ . '/../includes/inventory.php';
$u = require_login('admin');
$s = q("SELECT COUNT(*) total, COALESCE(SUM(status IN ('Submitted','Under Review')),0) pending, COALESCE(SUM(status IN ('Approved','Scheduled')),0) approved,
        COALESCE(SUM(status='In Progress'),0) inprog, COALESCE(SUM(status='Completed'),0) done, COALESCE(SUM(status='Rejected'),0) rejected FROM repair_requests")->fetch();
$users = (int)q("SELECT COUNT(*) FROM users WHERE role='user'")->fetchColumn();
$byCat = array_column(q('SELECT c.name, COUNT(r.id) c FROM categories c LEFT JOIN repair_requests r ON r.category_id = c.id GROUP BY c.id ORDER BY c.name')->fetchAll(), 'c', 'name');
$appt = ['Pending' => 0, 'Approved' => 0, 'Rescheduled' => 0];
foreach (q("SELECT status, COUNT(*) c FROM appointments WHERE appt_date >= CURDATE() AND status IN " . ACTIVE_APPT . " GROUP BY status")->fetchAll() as $r) $appt[$r['status']] = (int)$r['c'];
$activeN = (int)$s['pending'] + (int)$s['approved'] + (int)$s['inprog'];
$week = last7('SELECT DATE(created_at) d, COUNT(*) c FROM repair_requests WHERE created_at >= ? GROUP BY DATE(created_at)');
$recent = q('SELECT r.*, c.name AS category, t.full_name AS tech FROM repair_requests r JOIN categories c ON c.id = r.category_id LEFT JOIN technicians t ON t.id = r.technician_id ORDER BY r.id DESC LIMIT 5')->fetchAll();
$awaiting = q("SELECT su.*, r.title, t.full_name AS tech_name FROM status_updates su JOIN repair_requests r ON r.id = su.request_id JOIN technicians t ON t.id = su.technician_id WHERE su.status = 'Pending' ORDER BY su.id LIMIT 6")->fetchAll();
$upcoming = q("SELECT a.*, u.full_name FROM appointments a JOIN users u ON u.id = a.user_id WHERE a.appt_date >= CURDATE() AND a.status IN " . ACTIVE_APPT . " ORDER BY a.appt_date, a.time_slot LIMIT 5")->fetchAll();
$activity = q('SELECT h.*, r.title, u.full_name AS by_name FROM repair_status_history h JOIN repair_requests r ON r.id = h.request_id LEFT JOIN users u ON u.id = h.changed_by ORDER BY h.id DESC LIMIT 6')->fetchAll();
$inv = q("SELECT COUNT(*) rooms, COALESCE(SUM(total_chairs),0) chairs, COALESCE(SUM(good_chairs),0) good, COALESCE(SUM(damaged_chairs),0) damaged, COALESCE(SUM(broken_chairs),0) broken FROM inventory_rooms")->fetch();
$bcPending = (int)q("SELECT COUNT(*) FROM broken_chairs WHERE status='Pending Verification'")->fetchColumn();
$chairsByBuilding = array_column(q('SELECT building, COALESCE(SUM(total_chairs),0) c FROM inventory_rooms GROUP BY building ORDER BY c DESC LIMIT 8')->fetchAll(), 'c', 'building');
$fac = inv_totals();
$catTotals = array_column(q('SELECT c.name, COALESCE(SUM(i.total_qty),0) c FROM inventory_categories c LEFT JOIN inventory_items i ON i.category_id = c.id GROUP BY c.id ORDER BY c.sort_order, c.name')->fetchAll(), 'c', 'name');
$catIds = array_column(q('SELECT id, name FROM inventory_categories')->fetchAll(), 'id', 'name');
$facByBuilding = array_column(q("SELECT r.building, COALESCE(SUM(i.total_qty),0) c FROM rooms r LEFT JOIN inventory_items i ON i.room_id = r.id WHERE r.building <> '' GROUP BY r.building ORDER BY c DESC LIMIT 8")->fetchAll(), 'c', 'building');
$worstRooms = array_column(q("SELECT CONCAT(r.building, ' · ', r.name) AS room, COALESCE(SUM(i.damaged_qty) + SUM(i.broken_qty),0) c FROM rooms r JOIN inventory_items i ON i.room_id = r.id GROUP BY r.id HAVING c > 0 ORDER BY c DESC LIMIT 8")->fetchAll(), 'c', 'room');
$roomsWithIssues = (int)q('SELECT COUNT(DISTINCT room_id) FROM inventory_items WHERE damaged_qty > 0 OR broken_qty > 0 OR missing_qty > 0')->fetchColumn();
$catUrl = fn(string $name) => 'admin/facilities.php' . (isset($catIds[$name]) ? '?category=' . (int)$catIds[$name] : '');
$pageTitle = 'Admin dashboard'; $active = 'dashboard';
include __DIR__ . '/../includes/header.php'; ?>
<div class="quick"><a class="btn btn-primary" href="<?= url('admin/requests.php?status=Submitted') ?>">Review new requests</a><a class="btn btn-light" href="<?= url('admin/appointments.php?status=Pending') ?>">Pending appointments</a><a class="btn btn-light" href="<?= url('admin/categories.php') ?>">Manage categories</a><a class="btn btn-light" href="<?= url('admin/users.php') ?>">Manage users</a></div>
<div class="stats">
  <?= stat_card('Total requests', $s['total'], 'Requests logged', 'file', 'admin/requests.php') ?>
  <?= stat_card('Active requests', $activeN, 'Needs attention', 'clock', 'admin/requests.php?sort=priority') ?>
  <?= stat_card('Resolved requests', $s['done'], 'Completed successfully', 'check', 'admin/requests.php?status=Completed') ?>
  <?= stat_card('Registered users', $users, 'Students with accounts', 'users', 'admin/users.php') ?>
</div>
<div class="card duo">
  <?= glass_panel('Active requests', $activeN, ['Pending review' => $s['pending'], 'Approved / scheduled' => $s['approved'], 'In progress' => $s['inprog']], 'maroon', 'admin/requests.php') ?>
  <?= glass_panel('Upcoming appointments', array_sum($appt), $appt, 'gold', 'admin/appointments.php') ?>
</div>
<?php if ($awaiting): ?><div class="card" style="border-color:var(--brand)"><div class="card-head"><h3>Repairman updates awaiting confirmation</h3></div>
  <?php foreach ($awaiting as $a): ?><a class="mini-note" href="<?= url('admin/request_view.php?id=' . $a['request_id']) ?>"><strong><?= e(req_code($a['request_id'])) ?> · <?= e($a['title']) ?> <?= badge($a['proposed_status']) ?></strong><span><?= e($a['tech_name']) ?> · <?= e(fdt($a['submitted_at'])) ?></span></a><?php endforeach; ?></div><?php endif; ?>
<div class="chart-grid">
  <?= weekly_chart('Weekly requests', 'requests logged this week', $week) ?>
  <?= donut_card('Request status distribution', ['Active requests' => [$activeN, '#8c1d20'], 'Resolved requests' => [(int)$s['done'], '#d4a72c'], 'Rejected' => [(int)$s['rejected'], '#dcbcb6']]) ?>
</div>
<div class="toolbar"><div><h2 style="margin:0">Chair inventory</h2><p class="muted" style="margin:.2rem 0 0">Room-by-room counts and broken-chair verification.</p></div><a class="btn btn-light" href="<?= url('admin/inventory.php') ?>">Open inventory</a></div>
<div class="stats stats-6">
  <?= stat_card('Total rooms', $inv['rooms'], 'Rooms inventoried', 'grid', 'admin/inventory.php') ?>
  <?= stat_card('Total chairs', $inv['chairs'], 'All rooms combined', 'chair', 'admin/inventory.php?sort=total&dir=desc') ?>
  <?= stat_card('Good condition', $inv['good'], 'Ready to use', 'check', 'admin/inventory.php?condition=good') ?>
  <?= stat_card('Damaged chairs', $inv['damaged'], 'Needs repair', 'tool', 'admin/inventory.php?condition=damaged') ?>
  <?= stat_card('Broken chairs', $inv['broken'], 'Declared broken', 'shield', 'admin/inventory.php?condition=broken') ?>
  <?= stat_card('Pending verification', $bcPending, 'Broken reports to check', 'clock', 'admin/broken_chairs.php?status=' . urlencode('Pending Verification')) ?>
</div>
<div class="chart-grid">
  <div class="card"><div class="chart-head"><h3>Chairs by building</h3></div><?= $chairsByBuilding ? bar_chart($chairsByBuilding) : '<p class="empty">No inventory recorded yet.</p>' ?></div>
  <?= donut_card('Chair conditions', ['Good' => [(int)$inv['good'], '#14754a'], 'Damaged' => [(int)$inv['damaged'], '#a14a0a'], 'Broken' => [(int)$inv['broken'], '#a22b2b']], 'Total chairs') ?>
</div>
<div class="toolbar"><div><h2 style="margin:0">Classroom facilities &amp; equipment</h2><p class="muted" style="margin:.2rem 0 0">Every furniture, equipment, fixture and safety item recorded across all rooms.</p></div>
  <div class="row-actions"><a class="btn btn-light" href="<?= url('admin/facilities.php') ?>">Open facilities inventory</a><a class="btn btn-light" href="<?= url('admin/inventory_reports.php') ?>">Reports</a></div></div>
<div class="stats stats-6">
  <?= stat_card('Total buildings', $fac['buildings'], 'Buildings with rooms', 'building', 'admin/rooms.php') ?>
  <?= stat_card('Total rooms', $fac['rooms'], 'Registered classrooms', 'grid', 'admin/rooms.php') ?>
  <?= stat_card('Inventory items', $fac['total'], 'All facilities combined', 'box', 'admin/facilities.php?sort=total&dir=desc') ?>
  <?= stat_card('Total chairs', $inv['chairs'], 'From the chair inventory', 'chair', 'admin/inventory.php') ?>
  <?= stat_card('Furniture', $catTotals['Furniture'] ?? 0, 'Tables, cabinets, boards', 'box', $catUrl('Furniture')) ?>
  <?= stat_card('Electrical equipment', $catTotals['Electrical Equipment'] ?? 0, 'Fans, lights, outlets', 'tool', $catUrl('Electrical Equipment')) ?>
</div>
<div class="stats stats-6">
  <?= stat_card('Technology equipment', $catTotals['Technology Equipment'] ?? 0, 'Computers, projectors', 'file', $catUrl('Technology Equipment')) ?>
  <?= stat_card('Good items', $fac['good'], 'Ready to use', 'check', 'admin/facilities.php?condition=good') ?>
  <?= stat_card('Damaged items', $fac['damaged'], 'Usable but damaged', 'tool', 'admin/facilities.php?condition=damaged') ?>
  <?= stat_card('Broken items', $fac['broken'], 'Not usable', 'shield', 'admin/facilities.php?condition=broken') ?>
  <?= stat_card('Missing items', $fac['missing'], 'Cannot be located', 'search', 'admin/facilities.php?condition=missing') ?>
  <?= stat_card('Rooms with issues', $roomsWithIssues, 'Damaged, broken or missing', 'clock', 'admin/inventory_reports.php?report=damage') ?>
</div>
<div class="chart-grid">
  <div class="card"><div class="chart-head"><h3>Inventory by category</h3></div><?= array_sum($catTotals) ? bar_chart($catTotals) : '<p class="empty">No facilities recorded yet.</p>' ?></div>
  <?= donut_card('Item condition distribution', ['Good' => [(int)$fac['good'], '#14754a'], 'Damaged' => [(int)$fac['damaged'], '#a14a0a'], 'Broken' => [(int)$fac['broken'], '#a22b2b'], 'Missing' => [(int)$fac['missing'], '#4a3aa3']], 'Total items') ?>
</div>
<div class="chart-grid">
  <div class="card"><div class="chart-head"><h3>Inventory per building</h3></div><?= array_sum($facByBuilding) ? bar_chart($facByBuilding) : '<p class="empty">No rooms recorded yet.</p>' ?></div>
  <div class="card"><div class="chart-head"><h3>Rooms with the most damaged or broken items</h3></div><?= $worstRooms ? bar_chart($worstRooms) : '<p class="empty">No damaged or broken items recorded.</p>' ?></div>
</div>
<div class="card"><div class="tbl-head"><h3>Recent requests</h3>
  <form class="search search-sm" method="get" action="<?= url('admin/requests.php') ?>" role="search"><input type="search" name="q" placeholder="Search…" aria-label="Search requests"><button aria-label="Search"><?= icon('search') ?></button></form></div>
  <div class="table-wrap"><table><thead><tr><th>#</th><th>Request</th><th>Issue</th><th>Logged</th><th>Technician</th><th>Category</th><th>Location</th><th>Status</th><th>Action</th></tr></thead><tbody>
  <?php foreach ($recent as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><span class="chip"><?= e(req_code($r['id'])) ?></span></td><td><strong><?= e($r['title']) ?></strong></td><td><?= e(fdate($r['created_at'])) ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= e($r['category']) ?></td><td><?= e($r['location']) ?></td><td><?= badge($r['status']) ?></td>
    <td><a class="btn btn-light btn-sm" href="<?= url('admin/request_view.php?id=' . $r['id']) ?>">View</a></td></tr><?php endforeach;
  if (!$recent) echo empty_row(9, 'No requests yet.'); ?></tbody></table></div>
  <div class="tbl-foot"><span>Showing <?= $recent ? 1 : 0 ?> to <?= count($recent) ?> of <?= (int)$s['total'] ?> entries</span><a href="<?= url('admin/requests.php') ?>">View all requests</a></div></div>
<div class="grid-2">
  <div class="card"><div class="card-head"><h3>Requests by category</h3></div><?= bar_chart($byCat) ?></div>
  <div class="stack"><div class="card"><div class="card-head"><h3>Recent activity</h3></div>
    <?php foreach ($activity as $a): ?><a class="mini-note" href="<?= url('admin/request_view.php?id=' . $a['request_id']) ?>"><strong><?= e(req_code($a['request_id'])) ?> · <?= e($a['title']) ?> <?= badge($a['status']) ?></strong><span><?= e($a['by_name'] ?: 'System') ?> · <?= e(fdt($a['created_at'])) ?></span></a><?php endforeach;
    if (!$activity) echo '<p class="empty">No activity yet.</p>'; ?></div>
  <div class="card"><div class="card-head"><h3>Next appointments</h3></div>
    <?php foreach ($upcoming as $a): ?><div class="mini-note"><strong><?= e(fdate($a['appt_date'])) ?> · <?= e(slot_label($a['time_slot'])) ?> <?= badge($a['status']) ?></strong><span><?= e($a['full_name']) ?></span></div><?php endforeach;
    if (!$upcoming) echo '<p class="empty">No upcoming appointments.</p>'; ?></div></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
