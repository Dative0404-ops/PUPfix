<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
if ($u = current_user()) redirect(home_for($u));

$errors = []; $old = ['full_name' => '', 'student_id' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = ['full_name' => trim($_POST['full_name'] ?? ''), 'student_id' => normalize_student_id($_POST['student_id'] ?? ''), 'email' => strtolower(trim($_POST['email'] ?? '')), 'phone' => trim($_POST['phone'] ?? '')];
    $pass = $_POST['password'] ?? ''; $conf = $_POST['confirm'] ?? '';
    if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 100) $errors[] = 'Enter your full name (2 to 100 characters).';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) $errors[] = 'Enter a valid email address.';
    if ($old['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $old['phone'])) $errors[] = 'Phone number can only contain digits, spaces, + - and parentheses.';
    if (strlen($pass) < 8 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) $errors[] = 'Password must be at least 8 characters and include a letter and a number.';
    if ($pass !== $conf) $errors[] = 'Passwords do not match.';
    if ($e = student_id_error($old['student_id'], 0, $old['full_name'])) $errors[] = $e;
    if (filter_var($old['email'], FILTER_VALIDATE_EMAIL) && q('SELECT id FROM users WHERE email = ?', [$old['email']])->fetch()) $errors[] = 'An account with this email already exists.';
    if (!$errors) {
        try {
            q('INSERT INTO users (full_name, email, student_id, phone, password_hash, role) VALUES (?,?,?,?,?,?)',
              [$old['full_name'], $old['email'], $old['student_id'], $old['phone'] ?: null, password_hash($pass, PASSWORD_DEFAULT), 'user']);
            flash('success', 'Account created. You can sign in now.');
            redirect('login.php');
        } catch (PDOException $ex) {
            $errors[] = 'That email or student number is already registered.';
        }
    }
}
auth_top('Create account', 'Create your account', 'Register to report problems and track repairs.');
show_errors($errors); ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" maxlength="100" required>
  <label for="student_id">PUP student number</label><input id="student_id" name="student_id" value="<?= e($old['student_id']) ?>" maxlength="15" placeholder="2024-00000-CL-0" autocomplete="off" style="text-transform:uppercase" required>
  <small class="muted">Printed on the front of your PUP ID. Only PUP students can register.</small>
  <label for="email">Email address</label><input type="email" id="email" name="email" value="<?= e($old['email']) ?>" maxlength="150" required>
  <label for="phone">Phone (optional)</label><input id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="20">
  <?php pw_field('password', 'Password', 'new-password'); pw_field('confirm', 'Confirm password', 'new-password'); ?>
  <button class="btn btn-primary btn-block">Create account</button>
</form>
<p class="auth-links">Already registered? <a href="<?= url('login.php') ?>">Sign in</a></p>
<?php auth_bottom();
