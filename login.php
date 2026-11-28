<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
if ($u = current_user()) redirect(home_for($u));

$roles = ['admin' => 'admin', 'repairman' => 'technician']; // ?as=admin or ?as=repairman limits the page to that role
$as = $_GET['as'] ?? '';
$errors = []; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $as = $_POST['as'] ?? '';
    if (($_SESSION['lock_until'] ?? 0) > time()) {
        $errors[] = 'Too many failed attempts. Please wait a minute and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $pass === '') {
        $errors[] = 'Enter your email address and password.';
    } else {
        $row = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!$row || !password_verify($pass, $row['password_hash'])) {
            $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
            if ($_SESSION['fails'] >= 5) { $_SESSION['lock_until'] = time() + 60; $_SESSION['fails'] = 0; }
            $errors[] = 'Email or password is incorrect.';
        } elseif (!$row['is_active']) {
            $errors[] = 'This account is deactivated. Contact an administrator.';
        } elseif (isset($roles[$as]) && $row['role'] !== $roles[$as]) {
            $errors[] = 'This account cannot sign in on this page. Use the sign-in page for your role.';
        } else {
            session_regenerate_id(true);
            unset($_SESSION['fails'], $_SESSION['lock_until']);
            $_SESSION['uid'] = (int)$row['id'];
            $_SESSION['last'] = time();
            redirect(home_for($row));
        }
    }
}
$heading = ['admin' => 'Admin sign in', 'repairman' => 'Repairman sign in'][$as] ?? 'Sign in';
$sub = ['admin' => 'For PUPFix administrators only.', 'repairman' => 'Sign in to see your jobs and report progress.'][$as] ?? 'Welcome back. Sign in to manage your repair requests.';
auth_top($heading, $heading, $sub);
show_errors($errors); ?>
<form method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="as" value="<?= e(isset($roles[$as]) ? $as : '') ?>">
  <label for="email">Email address</label>
  <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
  <?php pw_field('password', 'Password', 'current-password'); ?>
  <p class="forgot"><a href="<?= url('forgot_password.php') ?>">Forgot password?</a></p>
  <button class="btn btn-primary btn-block">Sign in</button>
</form>
<p class="auth-links">
  <?php if (isset($roles[$as])): ?><a href="<?= url('login.php') ?>">Back to student sign in</a>
  <?php else: ?>No account yet? <a href="<?= url('register.php') ?>">Create one</a><br><a href="<?= url('login.php?as=repairman') ?>">Repairman sign in</a> · <a href="<?= url('login.php?as=admin') ?>">Admin sign in</a><?php endif; ?>
</p>
<?php auth_bottom();
