<?php
/** One-time page to create the first administrator. It locks itself once an admin exists. */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
$exists = (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
$errors = []; $old = ['full_name' => '', 'email' => ''];
if (!$exists && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = ['full_name' => trim($_POST['full_name'] ?? ''), 'email' => strtolower(trim($_POST['email'] ?? ''))];
    $pass = $_POST['password'] ?? '';
    if (mb_strlen($old['full_name']) < 2) $errors[] = 'Enter the administrator\'s full name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) $errors[] = 'Password must be at least 8 characters with a letter and a number.';
    if (!$errors) {
        q('INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?,?)', [$old['full_name'], $old['email'], password_hash($pass, PASSWORD_DEFAULT), 'admin']);
        flash('success', 'Administrator created. Sign in below, then delete setup.php.');
        redirect('login.php?as=admin');
    }
}
auth_top('Setup', 'First-time setup', $exists ? '' : 'Create the administrator account.');
if ($exists): ?>
  <div class="alert alert-info">An administrator already exists, so setup is locked. Delete setup.php from the project folder.</div>
  <p class="auth-links"><a href="<?= url('login.php?as=admin') ?>">Go to admin sign in</a></p>
<?php else: show_errors($errors); ?>
<form method="post" novalidate><?= csrf_field() ?>
  <label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" required>
  <label for="email">Email address</label><input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required>
  <?php pw_field('password', 'Password', 'new-password'); ?>
  <button class="btn btn-primary btn-block">Create administrator</button>
</form>
<?php endif; auth_bottom();
