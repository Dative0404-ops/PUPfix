<?php
/** Account settings for users and admins: profile, name, email, password, delete account. */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php'; // pw_field() helper
$u = require_login();
$errs = ['profile' => [], 'name' => [], 'email' => [], 'password' => [], 'delete' => []];
$next = $u['name_changed_at'] ? strtotime($u['name_changed_at'] . ' +' . NAME_COOLDOWN_DAYS . ' days') : 0;
$cooling = $next > time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['action'] ?? '';
    $now = date('Y-m-d H:i:s');

    if ($act === 'profile') {
        $phone = trim($_POST['phone'] ?? ''); $bio = trim($_POST['bio'] ?? '');
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) $errs['profile'][] = 'Phone number can only contain digits, spaces, + - and parentheses.';
        if (mb_strlen($bio) > 255) $errs['profile'][] = 'Bio can be up to 255 characters.';
        $sid = $u['student_id'];
        if ($u['role'] === 'user' && !$u['student_id'] && trim($_POST['student_id'] ?? '') !== '') {
            $cand = normalize_student_id($_POST['student_id']);
            if ($e = student_id_error($cand, (int)$u['id'], $u['full_name'])) $errs['profile'][] = $e; else $sid = $cand;
        }
        $avatar = $u['avatar']; $newFile = null; $f = $_FILES['avatar'] ?? null;
        if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = $f['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
            if ($f['error'] !== UPLOAD_ERR_OK) $errs['profile'][] = 'The photo could not be uploaded.';
            elseif ($f['size'] > MAX_AVATAR_BYTES) $errs['profile'][] = 'Profile photo must be 5 MB or smaller.';
            elseif (!isset($ext[$mime]) || !@getimagesize($f['tmp_name'])) $errs['profile'][] = 'Profile photo must be a JPG, PNG or WebP image.';
            else $newFile = bin2hex(random_bytes(16)) . '.' . $ext[$mime];
        }
        if (!$errs['profile']) {
            if ($newFile) {
                if (!is_dir(UPLOAD_DIR . 'avatars')) mkdir(UPLOAD_DIR . 'avatars', 0755, true);
                move_uploaded_file($f['tmp_name'], UPLOAD_DIR . 'avatars/' . $newFile);
                delete_avatar_file($u['avatar']); $avatar = $newFile;
            } elseif (!empty($_POST['remove_avatar'])) { delete_avatar_file($u['avatar']); $avatar = null; }
            q('UPDATE users SET phone = ?, bio = ?, avatar = ?, student_id = ? WHERE id = ?', [$phone ?: null, $bio ?: null, $avatar, $sid, $u['id']]);
            flash('success', 'Profile updated.');
            redirect('settings.php');
        }
    } elseif ($act === 'name') {
        $new = trim($_POST['full_name'] ?? '');
        if (mb_strlen($new) < 2 || mb_strlen($new) > 100) $errs['name'][] = 'Enter your full name (2 to 100 characters).';
        elseif ($new === $u['full_name']) $errs['name'][] = 'That is already your name.';
        elseif ($cooling) $errs['name'][] = 'You can change your name again on ' . date('F j, Y', $next) . '.';
        if (!$errs['name']) {
            q('UPDATE users SET full_name = ?, name_changed_at = ? WHERE id = ?', [$new, $now, $u['id']]);
            if ($u['role'] === 'technician') q('UPDATE technicians SET full_name = ? WHERE user_id = ?', [$new, $u['id']]);
            q("INSERT INTO profile_changes (user_id, field, old_value, new_value, created_at) VALUES (?, 'name', ?, ?, ?)", [$u['id'], $u['full_name'], $new, $now]);
            flash('success', 'Name updated. You can change it again after ' . date('F j, Y', strtotime("+" . NAME_COOLDOWN_DAYS . " days")) . '.');
            redirect('settings.php');
        }
    } elseif ($act === 'email') {
        $new = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 150) $errs['email'][] = 'Enter a valid email address.';
        elseif ($new === $u['email']) $errs['email'][] = 'That is already your email address.';
        elseif (q('SELECT id FROM users WHERE email = ? AND id <> ?', [$new, $u['id']])->fetch()) $errs['email'][] = 'Another account already uses that email.';
        elseif (!password_ok((int)$u['id'], $_POST['current_password'] ?? '')) $errs['email'][] = 'Your current password is incorrect (or too many attempts, wait a minute).';
        if (!$errs['email']) {
            q('UPDATE users SET email = ? WHERE id = ?', [$new, $u['id']]);
            q("INSERT INTO profile_changes (user_id, field, old_value, new_value, created_at) VALUES (?, 'email', ?, ?, ?)", [$u['id'], $u['email'], $new, $now]);
            flash('success', 'Email updated. Use the new address the next time you sign in.');
            redirect('settings.php');
        }
    } elseif ($act === 'password') {
        $new = $_POST['new_password'] ?? '';
        if (!strong_password($new)) $errs['password'][] = 'New password must be at least 8 characters with a letter and a number.';
        elseif ($new !== ($_POST['confirm'] ?? '')) $errs['password'][] = 'The new passwords do not match.';
        elseif ($new === ($_POST['current_password'] ?? '')) $errs['password'][] = 'Choose a password different from your current one.';
        elseif (!password_ok((int)$u['id'], $_POST['current_password'] ?? '')) $errs['password'][] = 'Your current password is incorrect (or too many attempts, wait a minute).';
        if (!$errs['password']) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            flash('success', 'Password changed.');
            redirect('settings.php');
        }
    } elseif ($act === 'delete') {
        if (trim($_POST['confirm_text'] ?? '') !== 'DELETE') $errs['delete'][] = 'Type DELETE in capital letters to confirm.';
        elseif ($u['role'] === 'admin' && (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id <> ?", [$u['id']])->fetchColumn() === 0) $errs['delete'][] = 'You are the only administrator. Make another user an admin before deleting this account.';
        elseif (!password_ok((int)$u['id'], $_POST['current_password'] ?? '')) $errs['delete'][] = 'Your current password is incorrect (or too many attempts, wait a minute).';
        if (!$errs['delete']) {
            $files = array_column(q('SELECT i.filename FROM request_images i JOIN repair_requests r ON r.id = i.request_id WHERE r.user_id = ?', [$u['id']])->fetchAll(), 'filename');
            q('DELETE FROM users WHERE id = ?', [$u['id']]); // requests, appointments, notifications cascade
            foreach ($files as $fn) @unlink(UPLOAD_DIR . basename($fn));
            delete_avatar_file($u['avatar']);
            $_SESSION = [];
            if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
            session_destroy(); session_start();
            flash('success', 'Your account and its data were deleted.');
            redirect('login.php');
        }
    }
}
$log = q('SELECT * FROM profile_changes WHERE user_id = ? ORDER BY id DESC LIMIT 8', [$u['id']])->fetchAll();
$pageTitle = 'Settings'; $active = 'settings';
include __DIR__ . '/includes/header.php';
$showErr = fn(string $k) => implode('', array_map(fn($m) => '<div class="alert alert-error">' . e($m) . '</div>', $errs[$k]));
?>
<div class="grid-2">
  <div class="stack">
    <form method="post" enctype="multipart/form-data" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="card-head"><h3>Profile</h3></div><?= $showErr('profile') ?>
      <div class="profile-row"><?= avatar_html($u, 'avatar-lg') ?>
        <div><label for="avatar" style="margin-top:0">Profile photo (JPG, PNG or WebP, up to 5 MB)</label><input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp">
        <?php if ($u['avatar']): ?><label class="check"><input type="checkbox" name="remove_avatar" value="1"> Remove current photo</label><?php endif; ?></div></div>
      <?php if ($u['role'] === 'user'): ?>
        <?php if ($u['student_id']): ?><label>PUP student number</label><p><strong><?= e($u['student_id']) ?></strong> <small class="muted">(cannot be changed)</small></p>
        <?php else: ?><label for="student_id">PUP student number</label><input id="student_id" name="student_id" maxlength="15" placeholder="2024-00000-CL-0" autocomplete="off" style="text-transform:uppercase"><small class="muted">Add it once. It cannot be changed afterwards.</small><?php endif; ?>
      <?php endif; ?>
      <label for="phone">Phone (optional)</label><input id="phone" name="phone" maxlength="20" value="<?= e($_POST['phone'] ?? $u['phone']) ?>">
      <label for="bio">Short bio (optional)</label><textarea id="bio" name="bio" rows="3" maxlength="255" placeholder="Course and section, office, or anything others should know"><?= e($_POST['bio'] ?? $u['bio']) ?></textarea>
      <div class="form-actions"><button class="btn btn-primary">Save profile</button></div>
    </form>

    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="name">
      <div class="card-head"><h3>Change name</h3></div><?= $showErr('name') ?>
      <p class="muted">Your name can be changed once every <?= NAME_COOLDOWN_DAYS ?> days. Every change is recorded.</p>
      <?php if ($cooling): ?><div class="alert alert-info">Last changed <?= e(fdate($u['name_changed_at'])) ?>. You can change it again on <strong><?= e(date('F j, Y', $next)) ?></strong>.</div>
      <?php elseif ($u['name_changed_at']): ?><p class="muted">Last changed <?= e(fdate($u['name_changed_at'])) ?>. You can change it now.</p><?php endif; ?>
      <label for="full_name">Full name</label><input id="full_name" name="full_name" maxlength="100" value="<?= e($_POST['full_name'] ?? $u['full_name']) ?>" <?= $cooling ? 'disabled' : '' ?> required>
      <div class="form-actions"><button class="btn btn-primary" <?= $cooling ? 'disabled' : '' ?>>Update name</button></div>
    </form>
  </div>

  <div class="stack">
    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="email">
      <div class="card-head"><h3>Change email</h3></div><?= $showErr('email') ?>
      <p class="muted">Current email: <strong><?= e($u['email']) ?></strong></p>
      <label for="email">New email address</label><input type="email" id="email" name="email" maxlength="150" value="<?= e($_POST['email'] ?? '') ?>" required>
      <?php pw_field('email_pw', 'Current password (to confirm)', 'current-password', 'current_password'); ?>
      <div class="form-actions"><button class="btn btn-primary">Update email</button></div>
    </form>

    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="card-head"><h3>Change password</h3></div><?= $showErr('password') ?>
      <?php pw_field('cur_pw', 'Current password', 'current-password', 'current_password'); ?>
      <?php pw_field('new_password', 'New password', 'new-password'); ?>
      <?php pw_field('confirm', 'Confirm new password', 'new-password'); ?>
      <div class="form-actions"><button class="btn btn-primary">Change password</button></div>
    </form>

    <?php if ($log): ?><div class="card"><div class="card-head"><h3>Recent account changes</h3></div>
      <?php foreach ($log as $l): ?><div class="mini-note"><strong><?= $l['field'] === 'name' ? 'Name' : 'Email' ?> changed</strong><span><?= e($l['old_value']) ?> → <?= e($l['new_value']) ?> · <?= e(fdt($l['created_at'])) ?></span></div><?php endforeach; ?></div><?php endif; ?>

    <form method="post" class="card danger" data-confirm="This permanently deletes your account and everything in it. Continue?" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <div class="card-head"><h3>Delete account</h3></div><?= $showErr('delete') ?>
      <p class="muted">This permanently removes your account, repair requests, photos, appointments and notifications. It cannot be undone.</p>
      <?php pw_field('del_pw', 'Current password', 'current-password', 'current_password'); ?>
      <label for="confirm_text">Type <strong>DELETE</strong> to confirm</label><input id="confirm_text" name="confirm_text" autocomplete="off" required>
      <div class="form-actions"><button class="btn btn-danger">Delete my account</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php';
