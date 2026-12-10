<?php
/** Official list of enrolled PUP student numbers. When it has entries, only listed numbers can register. */
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('admin');
$errors = [];
$oldNumbers = ''; $oldNames = '';
/** Split pasted text (or an import file) into trimmed, non-blank lines. */
function import_lines(string $text): array {
    $out = [];
    foreach (preg_split('/\R/', $text) as $line) { $line = trim($line); if ($line !== '') $out[] = $line; }
    return $out;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'delete') {
        q('DELETE FROM enrolled_students WHERE student_id = ?', [$_POST['student_id'] ?? '']);
        flash('success', 'Removed from the list. Existing accounts are not affected.');
        redirect('admin/students.php');
    }
    if (($_POST['action'] ?? '') === 'import') {
        // Two separate inputs — numbers and names — paired by line position.
        $numsText  = (string)($_POST['student_numbers'] ?? '');
        $namesText = (string)($_POST['names'] ?? '');
        $oldNumbers = $numsText; $oldNames = $namesText; // keep the admin's text when validation fails

        // Optional uploads: one file of numbers and one of names (each .csv/.txt, up to 1 MB).
        foreach ([['file_numbers', 'student number', 'numbers'], ['file_names', 'name', 'names']] as [$field, $what, $which]) {
            $f = $_FILES[$field] ?? null;
            if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                if ($f['size'] > 1048576) {
                    $errors[] = "The uploaded $what file is larger than 1 MB.";
                } elseif (!in_array(strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) {
                    $errors[] = "The uploaded $what file must be a .csv or .txt file.";
                } else {
                    $content = (string)file_get_contents($f['tmp_name']);
                    if ($which === 'numbers') $numsText .= "\n" . $content; else $namesText .= "\n" . $content;
                }
            }
        }

        $nums  = import_lines($numsText);
        $names = import_lines($namesText);

        if (!$errors && (count($nums) > 5000 || count($names) > 5000)) $errors[] = 'Import up to 5000 lines at a time.';
        if (!$errors && !$nums && !$names) $errors[] = 'Paste student numbers and the matching names, or choose files.';
        if (!$errors && count($nums) !== count($names)) {
            $errors[] = 'Student numbers: ' . count($nums) . ' lines, Names: ' . count($names) . ' lines. Both lists must have the same number of lines.';
        }

        if (!$errors) {
            // Per-line checks — every problem is collected and reported with its line number.
            $seen = [];
            foreach ($nums as $i => $raw) {
                $line = $i + 1;
                $sid  = normalize_student_id(trim($raw, " \t\"'\xEF\xBB\xBF"));
                $name = trim($names[$i], " \t\"'");
                if (!valid_student_id($sid)) {
                    $errors[] = "Line $line: \"$raw\" is not a valid PUP student number (example: 2024-00000-CL-0).";
                } elseif (isset($seen[$sid])) {
                    $errors[] = "Line $line: student number $sid appears more than once.";
                } else {
                    $seen[$sid] = $line;
                }
                if ($name === '') {
                    $errors[] = "Line $line: the name is missing.";
                } elseif (preg_match('/\d{4}-\d{5}-[A-Z]{2}-\d/i', $name)) {
                    $errors[] = "Line $line: the Names box should contain names only, but it looks like a student number was pasted there.";
                }
            }
        }

        if (!$errors) {
            $added = $updated = $dupes = 0;
            foreach ($nums as $i => $raw) {
                $sid  = normalize_student_id(trim($raw, " \t\"'\xEF\xBB\xBF"));
                $name = trim($names[$i], " \t\"'");
                $st = q('INSERT INTO enrolled_students (student_id, full_name, added_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE full_name = COALESCE(VALUES(full_name), full_name)', [$sid, $name !== '' ? mb_substr($name, 0, 100) : null, date('Y-m-d H:i:s')]);
                $n = $st->rowCount(); if ($n === 1) $added++; elseif ($n === 2) $updated++; else $dupes++;
            }
            flash($added ? 'success' : 'error', "Added $added new, updated $updated name(s), unchanged $dupes.");
            redirect('admin/students.php');
        }
    }
}
$qs = trim($_GET['q'] ?? '');
$reg = $_GET['reg'] ?? '';
$sort = $_GET['sort'] ?? 'id';
$dir  = strtolower($_GET['dir'] ?? '') === 'desc' ? 'desc' : 'asc';
$per  = (int)($_GET['per'] ?? 10);
if (!in_array($per, [10, 25, 50, 100], true)) $per = 10;
$where = ['1=1']; $p = [];
if ($qs !== '') { $where[] = '(e.student_id LIKE ? OR e.full_name LIKE ?)'; array_push($p, "%$qs%", "%$qs%"); }
if ($reg === 'registered') $where[] = 'us.id IS NOT NULL';
if ($reg === 'pending')    $where[] = 'us.id IS NULL';
$orders = ['id' => 'e.student_id', 'name' => 'e.full_name', 'added' => 'e.added_at'];
$orderCol = $orders[$sort] ?? $orders['id'];
$w = implode(' AND ', $where);
$listed = (int)q('SELECT COUNT(*) FROM enrolled_students')->fetchColumn();
$registered = (int)q('SELECT COUNT(*) FROM enrolled_students e JOIN users us ON us.student_id = e.student_id')->fetchColumn();
$total = (int)q("SELECT COUNT(*) FROM enrolled_students e LEFT JOIN users us ON us.student_id = e.student_id WHERE $w", $p)->fetchColumn();
[$page, $pages, $off, $per] = paginate($total, $per);
$rows = q("SELECT e.*, us.full_name AS account FROM enrolled_students e LEFT JOIN users us ON us.student_id = e.student_id WHERE $w ORDER BY $orderCol $dir, e.student_id LIMIT $per OFFSET $off", $p)->fetchAll();
$pageTitle = 'Student IDs'; $active = 'students';
include __DIR__ . '/../includes/header.php'; ?>
<?php if ($errors): ?>
<div id="import-errors" class="alert alert-error" role="alert" aria-live="assertive">
  <strong>Nothing was imported. Please fix the following:</strong>
  <ul class="err-list"><?php foreach (array_slice($errors, 0, 50) as $m): ?><li><?= e($m) ?></li><?php endforeach;
    if (count($errors) > 50) echo '<li>…and ' . (count($errors) - 50) . ' more.</li>'; ?></ul>
</div>
<?php else: ?>
<div id="import-errors" class="alert alert-error" role="alert" aria-live="assertive" hidden></div>
<?php endif; ?>
<div class="alert alert-info"><?= $listed
    ? 'Only the <strong>' . $listed . '</strong> student numbers below can create an account. Anything else is rejected.'
    : '<strong>Registration is closed.</strong> Import the official list of student numbers so students can register.' ?></div>
<div class="grid-2 asym">
  <div class="stack">
    <form class="filters card" method="get"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search student number or name">
      <select name="reg"><option value="">Any registration</option><option value="registered" <?= $reg === 'registered' ? 'selected' : '' ?>>Registered</option><option value="pending" <?= $reg === 'pending' ? 'selected' : '' ?>>Not registered</option></select>
      <select name="sort"><?php foreach (['id' => 'Sort: Student number', 'name' => 'Sort: Name', 'added' => 'Sort: Date added'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <select name="dir"><option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option><option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option></select>
      <?= per_page($per) ?>
      <button class="btn btn-primary">Apply</button><a class="btn btn-light" href="?">Clear</a></form>
    <div class="card sid-table"><div class="card-head"><h3><?= $listed ?> listed · <?= $registered ?> registered</h3></div><div class="table-wrap"><table>
      <thead><tr><th><?= sort_link('id', 'Student number', $sort, $dir) ?></th><th><?= sort_link('name', 'Name on list', $sort, $dir) ?></th><th>Account</th><th><?= sort_link('added', 'Added', $sort, $dir) ?></th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?><tr><td><strong><?= e($r['student_id']) ?></strong></td><td><?= e($r['full_name'] ?: '—') ?></td><td><?= $r['account'] ? badge('Active') . ' ' . e($r['account']) : '<span class="muted">Not registered</span>' ?></td>
        <td><small class="muted"><?= e(fdate($r['added_at'])) ?></small></td>
        <td><form method="post" data-confirm="Remove this student number from the list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="student_id" value="<?= e($r['student_id']) ?>"><button class="btn btn-danger btn-sm">Remove</button></form></td></tr>
      <?php endforeach; if (!$rows) echo empty_row(5, $listed ? 'No matches.' : 'Nothing imported yet.'); ?></tbody></table></div>
      <div class="tbl-foot"><span><?= showing($total, $off, count($rows), 'record') ?></span></div></div>
    <?= pager($page, $pages) ?>
  </div>
  <?php $numLines = count(import_lines($oldNumbers)); $nameLines = count(import_lines($oldNames)); ?>
  <form method="post" enctype="multipart/form-data" class="card" novalidate data-pair-form><?= csrf_field() ?><input type="hidden" name="action" value="import">
    <div class="card-head"><h3>Import student numbers</h3></div>
    <p class="muted">Paste the student numbers in the first box and the matching names in the second, in the same order (SURNAME, Given names). Registration later checks that each student types a matching name. A .csv or .txt file works too.</p>
    <div class="import-pair">
      <div>
        <label for="student_numbers">Student numbers</label>
        <textarea id="student_numbers" name="student_numbers" class="mono" rows="8" wrap="off" spellcheck="false" placeholder="2024-00000-CL-0&#10;2024-00001-CL-0" data-pair data-pair-label="Student numbers" data-count-out="numbers-count" aria-describedby="numbers-count import-errors"><?= e($oldNumbers) ?></textarea>
        <p class="line-count" id="numbers-count" aria-live="polite"><?= $numLines ?> <?= $numLines === 1 ? 'line' : 'lines' ?> entered</p>
      </div>
      <div>
        <label for="names">Names (SURNAME, Given names)</label>
        <textarea id="names" name="names" class="mono" rows="8" wrap="off" spellcheck="false" placeholder="DELA CRUZ, JUAN ANDRES&#10;SANTOS, MARIA" data-pair data-pair-label="Names" data-count-out="names-count" aria-describedby="names-count import-errors"><?= e($oldNames) ?></textarea>
        <p class="line-count" id="names-count" aria-live="polite"><?= $nameLines ?> <?= $nameLines === 1 ? 'line' : 'lines' ?> entered</p>
      </div>
      <div>
        <label for="file_numbers">Upload student numbers (.csv/.txt, up to 1 MB)</label>
        <input type="file" id="file_numbers" name="file_numbers" accept=".csv,.txt,text/csv,text/plain">
      </div>
      <div>
        <label for="file_names">Upload names (.csv/.txt, up to 1 MB)</label>
        <input type="file" id="file_names" name="file_names" accept=".csv,.txt,text/csv,text/plain">
      </div>
    </div>
    <p class="count-warning" id="count-warning" data-pair-warning role="alert" aria-live="polite" hidden></p>
    <button class="btn btn-primary btn-block" type="submit" data-pair-submit>Import</button>
  </form>
</div>
<?php include __DIR__ . '/../includes/footer.php';
