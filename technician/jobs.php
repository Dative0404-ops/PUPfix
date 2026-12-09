<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('technician');
$tid = technician_id_for($u);
$show = $_GET['show'] ?? 'open'; $qs = trim($_GET['q'] ?? '');
$cat    = (int)($_GET['category'] ?? 0);
$prio   = $_GET['priority'] ?? '';
$status = $_GET['status'] ?? '';
$sort   = $_GET['sort'] ?? 'priority';
$dir    = strtolower($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
$per    = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;
$where = ['r.technician_id = ?']; $p = [(int)$tid];
if ($show === 'open') $where[] = "r.status IN ('Approved','Scheduled','In Progress')";
elseif ($show === 'waiting') $where[] = "EXISTS (SELECT 1 FROM status_updates su WHERE su.request_id = r.id AND su.status = 'Pending')";
elseif ($show === 'done') $where[] = "r.status = 'Completed'";
if ($qs !== '') {
    $idq = preg_match('/^(?:pf-?)?0*(\d+)$/i', $qs, $m) ? (int)$m[1] : 0;
    $where[] = '(r.title LIKE ? OR r.location LIKE ? OR r.id = ?)'; array_push($p, "%$qs%", "%$qs%", $idq);
}
if ($cat) { $where[] = 'r.category_id = ?'; $p[] = $cat; }
if (in_array($prio, PRIORITIES, true)) { $where[] = 'r.priority = ?'; $p[] = $prio; }
if (in_array($status, STATUSES, true)) { $where[] = 'r.status = ?'; $p[] = $status; }
$orders = ['priority' => "FIELD(r.priority,'Low','Medium','High','Urgent')", 'scheduled' => 'r.scheduled_date', 'submitted' => 'r.id', 'status' => 'r.status'];
$orderCol = $orders[$sort] ?? $orders['priority'];
$w = implode(' AND ', $where);
$total = $tid ? (int)q("SELECT COUNT(*) FROM repair_requests r WHERE $w", $p)->fetchColumn() : 0;
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = $tid ? q("SELECT r.*, c.name AS category, (SELECT COUNT(*) FROM status_updates su WHERE su.request_id = r.id AND su.status = 'Pending') AS waiting FROM repair_requests r JOIN categories c ON c.id = r.category_id WHERE $w ORDER BY $orderCol $dir, r.id DESC LIMIT $per OFFSET $off", $p)->fetchAll() : [];
$cats = q('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$pageTitle = 'My jobs'; $active = 'jobs';
include __DIR__ . '/../includes/header.php'; ?>
<div class="toolbar"><div class="tabs"><?php foreach (['open' => 'Active', 'waiting' => 'Awaiting confirmation', 'done' => 'Completed', 'all' => 'All'] as $k => $l): ?><a class="<?= $show === $k ? 'on' : '' ?>" href="?show=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div></div>
<form method="get" class="filters card"><input type="hidden" name="show" value="<?= e($show) ?>">
  <input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search title, location or PF-00012">
  <select name="category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="priority"><option value="">All priorities</option><?php foreach (PRIORITIES as $x): ?><option <?= $prio === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
  <select name="status"><option value="">All statuses</option><?php foreach (STATUSES as $x): ?><option <?= $status === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select>
  <select name="sort"><?php foreach (['priority' => 'Sort: Priority', 'scheduled' => 'Sort: Scheduled date', 'submitted' => 'Sort: Submitted', 'status' => 'Sort: Status'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
  <?= per_page($per) ?>
  <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?show=<?= e($show) ?>">Clear</a>
</form>
<div class="card"><div class="table-wrap"><table>
  <thead><tr><th><?= sort_link('submitted', 'Job', $sort, $dir) ?></th><th><?= sort_link('priority', 'Priority', $sort, $dir) ?></th><th><?= sort_link('status', 'Status', $sort, $dir) ?></th><th><?= sort_link('scheduled', 'Scheduled', $sort, $dir) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e(req_code($r['id'])) ?> · <?= e($r['location']) ?></small></td><td><?= badge($r['priority']) ?></td>
  <td><?= badge($r['status']) ?><?= $r['waiting'] ? '<br><small class="muted">Update awaiting confirmation</small>' : '' ?></td><td><?= e(fdate($r['scheduled_date'])) ?></td>
  <td><a class="btn btn-primary btn-sm" href="<?= url('technician/job.php?id=' . $r['id']) ?>">Open</a></td></tr><?php endforeach;
  if (!$rows) echo empty_row(5, 'No jobs here.'); ?></tbody></table></div>
<div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'job') ?></span></div></div>
<?= pager($page, $pages) ?>
<?php include __DIR__ . '/../includes/footer.php';
