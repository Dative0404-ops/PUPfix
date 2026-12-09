<?php
require_once __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (isset($_GET['open'])) { // mark one as read, then go to its page
    $n = q('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int)$_GET['open'], $u['id']])->fetch();
    if ($n) { q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]); redirect($n['link'] ?: 'notifications.php'); }
    redirect('notifications.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'read_all') { q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]); flash('success', 'All notifications marked as read.'); }
    if (($_POST['action'] ?? '') === 'read_one') q('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [(int)$_POST['id'], $u['id']]);
    redirect('notifications.php');
}
$show = $_GET['show'] ?? '';
$qs   = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'newest';
$per  = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;
$where = ['user_id = ?']; $p = [$u['id']];
if ($show === 'unread') $where[] = 'is_read = 0';
if ($qs !== '') { $where[] = '(title LIKE ? OR message LIKE ?)'; array_push($p, "%$qs%", "%$qs%"); }
$w = implode(' AND ', $where);
$orderSql = $sort === 'oldest' ? 'id ASC' : 'id DESC';
$total = (int)q("SELECT COUNT(*) FROM notifications WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT * FROM notifications WHERE $w ORDER BY $orderSql LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Notifications'; $active = 'notifications';
include __DIR__ . '/includes/header.php'; ?>
<div class="toolbar">
  <div class="tabs"><a class="<?= $show === 'unread' ? '' : 'on' ?>" href="?">All</a><a class="<?= $show === 'unread' ? 'on' : '' ?>" href="?show=unread">Unread</a></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-light">Mark all as read</button></form>
</div>
<form class="filters card" method="get">
  <?php if ($show === 'unread'): ?><input type="hidden" name="show" value="unread"><?php endif; ?>
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search notifications">
  <select name="sort"><option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option><option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option></select>
  <?= per_page($per) ?>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?<?= $show === 'unread' ? 'show=unread' : '' ?>">Clear</a>
</form>
<div class="card">
  <?php if (!$rows): ?><p class="empty">No notifications here yet.</p><?php endif; ?>
  <?php foreach ($rows as $n): ?>
    <div class="note <?= $n['is_read'] ? '' : 'unread' ?>">
      <div><strong><?= e($n['title']) ?></strong><p><?= e($n['message']) ?></p><small class="muted"><?= e(fdt($n['created_at'])) ?></small></div>
      <div class="row-actions">
        <?php if ($n['link']): ?><a class="btn btn-light btn-sm" href="<?= url('notifications.php?open=' . $n['id']) ?>">Open</a><?php endif; ?>
        <?php if (!$n['is_read']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_one"><input type="hidden" name="id" value="<?= $n['id'] ?>"><button class="btn btn-light btn-sm">Mark read</button></form><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'notification') ?></span></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/includes/footer.php';
