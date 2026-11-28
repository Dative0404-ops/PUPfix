<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('user');
$r = q('SELECT r.*, c.name AS category, t.full_name AS tech FROM repair_requests r JOIN categories c ON c.id = r.category_id LEFT JOIN technicians t ON t.id = r.technician_id WHERE r.id = ? AND r.user_id = ?', [(int)($_GET['id'] ?? 0), $u['id']])->fetch();
if (!$r) { flash('error', 'That request was not found.'); redirect('user/requests.php'); }
$imgs = q('SELECT id FROM request_images WHERE request_id = ?', [$r['id']])->fetchAll();
$pageTitle = req_code($r['id']); $active = 'requests';
include __DIR__ . '/../includes/header.php'; ?>
<div class="card" data-autorefresh="30">
  <div class="card-head"><div><h2><?= e($r['title']) ?></h2><small class="muted">Submitted <?= e(fdt($r['created_at'])) ?></small></div><?= badge($r['status']) ?></div>
  <?= stepper($r['status']) ?>
</div>
<div class="grid-2">
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Request details</h3></div>
      <dl class="details">
        <dt>Category</dt><dd><?= e($r['category']) ?></dd><dt>Priority</dt><dd><?= badge($r['priority']) ?></dd>
        <dt>Location</dt><dd><?= e($r['location']) ?></dd><dt>Preferred date</dt><dd><?= e(fdate($r['preferred_date'])) ?></dd>
        <dt>Scheduled repair</dt><dd><?= e(fdate($r['scheduled_date'])) ?></dd><dt>Technician</dt><dd><?= e($r['tech'] ?: 'Not assigned yet') ?></dd>
        <dt>Description</dt><dd><?= nl2br(e($r['description'])) ?></dd>
        <?php if ($r['additional_notes']): ?><dt>Your notes</dt><dd><?= nl2br(e($r['additional_notes'])) ?></dd><?php endif; ?>
        <?php if ($r['admin_remarks']): ?><dt>Latest remarks</dt><dd><?= nl2br(e($r['admin_remarks'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($imgs): ?><div class="thumbs"><?php foreach ($imgs as $i): ?><a href="<?= url('image.php?id=' . $i['id']) ?>" target="_blank" rel="noopener"><img src="<?= url('image.php?id=' . $i['id']) ?>" alt="Photo of the problem" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
    </div>
    <a class="btn btn-light" href="<?= url('user/appointments.php') ?>">Book an appointment</a>
  </div>
  <div class="card"><div class="card-head"><h3>Progress timeline</h3></div><?= render_timeline(history_for((int)$r['id'])) ?></div>
</div>
<?php include __DIR__ . '/../includes/footer.php';
