<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
if ($u = current_user()) redirect(home_for($u));

$errors = []; $sent = false; $devLink = null; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    } else {
        $user = q('SELECT id, full_name, email FROM users WHERE email = ? AND is_active = 1', [$email])->fetch();
        // At most 3 reset requests per hour per account.
        if ($user && (int)q('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?', [$user['id'], date('Y-m-d H:i:s', time() - 3600)])->fetchColumn() < 3) {
            $token = bin2hex(random_bytes(32));
            q('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [date('Y-m-d H:i:s'), $user['id']]);
            q('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?,?,?,?)', [$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), date('Y-m-d H:i:s')]);
            if (MAIL_DRIVER === 'smtp') {
                $link = rtrim(APP_URL, '/') . '/reset_password.php?token=' . $token;
                send_mail($user['email'], 'Reset your PUPFix password', "Hi {$user['full_name']},\n\nWe received a request to reset your PUPFix password. Open this link within 1 hour to choose a new one:\n\n$link\n\nIf you did not ask for this, you can ignore this email. Your password will not change.\n\nPUPFix");
            } else {
                $devLink = url('reset_password.php?token=' . $token);
            }
        }
        $sent = true; // same answer whether or not the account exists
    }
}
auth_top('Forgot password', 'Forgot your password?', $sent ? '' : 'Enter your account email and we will help you choose a new password.');
if ($sent): ?>
  <div class="alert alert-success">If an account exists for <strong><?= e($email) ?></strong>, a reset link has been sent. It expires in 1 hour.</div>
  <?php if ($devLink): ?><div class="alert alert-info"><strong>Development mode:</strong> email sending is not set up, so the link is shown here instead. <a href="<?= e($devLink) ?>">Open the reset link</a>.<br><small>Set <code>MAIL_DRIVER</code> to <code>smtp</code> in config/config.php to send real emails.</small></div><?php endif; ?>
  <p class="auth-links"><a href="<?= url('login.php') ?>">Back to sign in</a></p>
<?php else: show_errors($errors); ?>
<form method="post" novalidate><?= csrf_field() ?>
  <label for="email">Email address</label><input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
  <button class="btn btn-primary btn-block">Send reset link</button>
</form>
<p class="auth-links"><a href="<?= url('login.php') ?>">Back to sign in</a></p>
<?php endif; auth_bottom();
