<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('user');
$qs = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $cat = (int)($_GET['category'] ?? 0); $sort = $_GET['sort'] ?? 'newest';
$where = ['r.user_id = ?']; $p = [$u['id']];
if ($qs !== '') {
    $idq = preg_match('/^(?:pf-?)?0*(\d+)$/i', $qs, $m) ? (int)$m[1] : 0;
    $where[] = '(r.title LIKE ? OR r.location LIKE ? OR r.id = ?)'; array_push($p, "%$qs%", "%$qs%", $idq);
}
if (in_array($status, STATUSES, true)) { $where[] = 'r.status = ?'; $p[] = $status; }
if ($cat) { $where[] = 'r.category_id = ?'; $p[] = $cat; }
$orders = ['newest' => 'r.id DESC', 'oldest' => 'r.id ASC', 'priority' => "FIELD(r.priority,'Urgent','High','Medium','Low'), r.id DESC", 'status' => 'r.status, r.id DESC'];
$order = $orders[$sort] ?? $orders['newest'];
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM repair_requests r WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total);
$rows = q("SELECT r.*, c.name AS category FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE $w ORDER BY $order LIMIT $per OFFSET $off", $p)->fetchAll();
$cats = q('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$pageTitle = 'My requests'; $active = 'requests';
include __DIR__ . '/../includes/header.php'; ?>
<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search title, location or PF-00012">
  <select name="status"><option value="">All statuses</option><?php foreach (STATUSES as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <select name="category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="sort"><?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'priority' => 'Priority', 'status' => 'Status'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a>
</form>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th>Request</th><th>Category</th><th>Priority</th><th>Status</th><th>Submitted</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e(req_code($r['id'])) ?> · <?= e($r['location']) ?></small></td><td><?= e($r['category']) ?></td><td><?= badge($r['priority']) ?></td><td><?= badge($r['status']) ?></td><td><?= e(fdate($r['created_at'])) ?></td>
    <td><a class="btn btn-light btn-sm" href="<?= url('user/track.php?id=' . $r['id']) ?>">Track</a></td></tr>
  <?php endforeach; if (!$rows) echo empty_row(6, 'No requests match these filters.'); ?>
</tbody></table></div></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/../includes/footer.php';
