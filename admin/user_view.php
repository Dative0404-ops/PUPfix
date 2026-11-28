<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$me = require_login('admin');
$t = q('SELECT id, full_name, email, student_id, phone, role, is_active, created_at FROM users WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$t) { flash('error', 'User not found.'); redirect('admin/users.php'); }
$reqs = q('SELECT r.*, c.name AS category FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE r.user_id = ? ORDER BY r.id DESC', [$t['id']])->fetchAll();
$appts = (int)q('SELECT COUNT(*) FROM appointments WHERE user_id = ?', [$t['id']])->fetchColumn();
$pageTitle = 'User details'; $active = 'users';
include __DIR__ . '/../includes/header.php'; ?>
<div class="card"><div class="card-head"><h2><?= e($t['full_name']) ?></h2><?= $t['is_active'] ? badge('Active') : badge('Deactivated') ?></div>
  <dl class="details"><dt>Email</dt><dd><?= e($t['email']) ?></dd><dt>Student number</dt><dd><?= e($t['student_id'] ?: '—') ?></dd><dt>Phone</dt><dd><?= e($t['phone'] ?: '—') ?></dd><dt>Role</dt><dd><?= ['admin' => 'Administrator', 'technician' => 'Repairman'][$t['role']] ?? 'User' ?></dd>
  <dt>Joined</dt><dd><?= e(fdt($t['created_at'])) ?></dd><dt>Appointments</dt><dd><?= $appts ?></dd></dl></div>
<div class="card"><div class="card-head"><h3>Repair request history</h3></div><div class="table-wrap"><table>
  <thead><tr><th>Request</th><th>Category</th><th>Priority</th><th>Status</th><th>Submitted</th><th></th></tr></thead><tbody>
  <?php foreach ($reqs as $r): ?><tr><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e(req_code($r['id'])) ?></small></td><td><?= e($r['category']) ?></td><td><?= badge($r['priority']) ?></td><td><?= badge($r['status']) ?></td><td><?= e(fdate($r['created_at'])) ?></td>
  <td><a class="btn btn-light btn-sm" href="<?= url('admin/request_view.php?id=' . $r['id']) ?>">Open</a></td></tr><?php endforeach;
  if (!$reqs) echo empty_row(6, 'This user has not submitted any requests.'); ?></tbody></table></div></div>
<a class="btn btn-light" href="<?= url('admin/users.php') ?>">Back to users</a>
<?php include __DIR__ . '/../includes/footer.php';
