<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$u = require_login('user');
$cats = q('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$old = ['title' => '', 'category_id' => '', 'description' => '', 'location' => '', 'priority' => 'Medium', 'preferred_date' => '', 'additional_notes' => ''];
$errors = [];
$tooBig = $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
if ($tooBig) {
    $errors[] = 'The photos are bigger than the server allows in one upload (post_max_size is ' . ini_get('post_max_size') . '). Use fewer or smaller photos, or raise the limit as described in the README.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach ($old as $k => $_) $old[$k] = trim($_POST[$k] ?? $old[$k]);
    if (mb_strlen($old['title']) < 5 || mb_strlen($old['title']) > 150) $errors[] = 'Title must be 5 to 150 characters.';
    if (!in_array((int)$old['category_id'], array_map('intval', array_column($cats, 'id')), true)) $errors[] = 'Choose a category.';
    if (mb_strlen($old['description']) < 10) $errors[] = 'Describe the problem in at least 10 characters.';
    if (!in_array($old['location'], flat_locations(), true)) $errors[] = 'Choose the location of the problem.';
    if (!in_array($old['priority'], PRIORITIES, true)) $errors[] = 'Choose a priority.';
    $pd = DateTime::createFromFormat('Y-m-d', $old['preferred_date']);
    if (!$pd || $pd->format('Y-m-d') !== $old['preferred_date'] || $old['preferred_date'] < date('Y-m-d')) $errors[] = 'Preferred repair date must be today or later.';
    $errors = array_merge($errors, validate_images());
    if (!$errors) {
        db()->beginTransaction();
        q('INSERT INTO repair_requests (user_id, category_id, title, description, location, priority, preferred_date, additional_notes) VALUES (?,?,?,?,?,?,?,?)',
          [$u['id'], (int)$old['category_id'], $old['title'], $old['description'], $old['location'], $old['priority'], $old['preferred_date'], $old['additional_notes'] ?: null]);
        $rid = (int)db()->lastInsertId();
        add_history($rid, 'Submitted', 'Request submitted.', (int)$u['id']);
        db()->commit();
        store_images($rid);
        notify((int)$u['id'], 'Repair request submitted', req_code($rid) . ' "' . $old['title'] . '" was submitted and is waiting for review.', 'user/track.php?id=' . $rid);
        notify_admins('New repair request', $u['full_name'] . ' submitted ' . req_code($rid) . ' (' . $old['priority'] . ' priority).', 'admin/request_view.php?id=' . $rid);
        flash('success', 'Request submitted. You can follow its progress here.');
        redirect('user/track.php?id=' . $rid);
    }
}
$pageTitle = 'New repair request'; $active = 'new';
include __DIR__ . '/../includes/header.php';
foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; ?>
<form method="post" enctype="multipart/form-data" class="card form-grid" novalidate>
  <?= csrf_field() ?>
  <div class="span-2"><label for="title">Request title</label><input id="title" name="title" value="<?= e($old['title']) ?>" maxlength="150" placeholder="e.g. Broken aircon in Room 204" required></div>
  <div><label for="category_id">Category</label><select id="category_id" name="category_id" required><option value="">Select a category</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$old['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label for="priority">Priority</label><select id="priority" name="priority"><?php foreach (PRIORITIES as $p): ?><option <?= $old['priority'] === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></div>
  <div><label for="location">Location of the problem</label><select id="location" name="location" required><option value="">Select a location</option>
    <?php foreach (locations() as $group => $rooms): ?><optgroup label="<?= e($group) ?>"><?php foreach ((array)$rooms as $room): ?><option <?= $old['location'] === (string)$room ? 'selected' : '' ?>><?= e($room) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div>
  <div><label for="preferred_date">Preferred repair date</label><input type="date" id="preferred_date" name="preferred_date" min="<?= date('Y-m-d') ?>" value="<?= e($old['preferred_date']) ?>" required></div>
  <div class="span-2"><label for="description">Description of the problem</label><textarea id="description" name="description" rows="5" required><?= e($old['description']) ?></textarea></div>
  <div class="span-2"><label for="images">Photos (optional, up to <?= MAX_IMAGES ?> JPG, PNG or WebP files, <?= (int)(MAX_UPLOAD_BYTES / 1048576) ?> MB each)</label>
    <input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-max="<?= MAX_IMAGES ?>" data-max-bytes="<?= MAX_UPLOAD_BYTES ?>"><small class="file-note muted"></small></div>
  <div class="span-2"><label for="additional_notes">Additional notes (optional)</label><textarea id="additional_notes" name="additional_notes" rows="3"><?= e($old['additional_notes']) ?></textarea></div>
  <div class="span-2 form-actions"><a class="btn btn-light" href="<?= url('user/dashboard.php') ?>">Cancel</a><button class="btn btn-primary">Submit request</button></div>
</form>
<?php include __DIR__ . '/../includes/footer.php';
