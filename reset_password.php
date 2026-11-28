<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
if ($u = current_user()) redirect(home_for($u));

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$row = preg_match('/^[a-f0-9]{64}$/', $token)
    ? q('SELECT pr.id, pr.user_id FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ? AND u.is_active = 1', [hash('sha256', $token), date('Y-m-d H:i:s')])->fetch()
    : false;
$errors = [];
if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $new = $_POST['password'] ?? '';
    if (!strong_password($new)) $errors[] = 'Password must be at least 8 characters with a letter and a number.';
    elseif ($new !== ($_POST['confirm'] ?? '')) $errors[] = 'Passwords do not match.';
    else {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $row['user_id']]);
        q('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [date('Y-m-d H:i:s'), $row['user_id']]);
        notify((int)$row['user_id'], 'Password changed', 'Your password was reset using the forgot-password link. If this was not you, contact an administrator.', 'settings.php');
        flash('success', 'Password updated. You can sign in with your new password.');
        redirect('login.php');
    }
}
auth_top('Reset password', $row ? 'Choose a new password' : 'Link not valid', $row ? 'Pick a password you have not used before.' : '');
if (!$row): ?>
  <div class="alert alert-error">This reset link is invalid, already used or expired.</div>
  <p class="auth-links"><a href="<?= url('forgot_password.php') ?>">Request a new link</a></p>
<?php else: show_errors($errors); ?>
<form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
  <?php pw_field('password', 'New password', 'new-password'); pw_field('confirm', 'Confirm new password', 'new-password'); ?>
  <button class="btn btn-primary btn-block">Update password</button>
</form>
<?php endif; auth_bottom();
