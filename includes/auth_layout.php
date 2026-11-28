<?php
/** Shared shell for the sign-in, registration and setup pages. */
function auth_top(string $title, string $heading, string $sub = ''): void { ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#4d0d10">
<title><?= e($title) ?> – PUPFix</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="<?= url('assets/css/style.css') ?>?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>"></head>
<body class="auth">
<section class="auth-side"><div class="brand"><span class="brand-mark">PF</span>PUPFix</div>
  <h2>Report it. Book it. Track it.</h2>
  <p>Send repair requests with photos, book a time slot with maintenance and follow every status update until the job is done.</p></section>
<section class="auth-main"><div class="auth-card"><div class="brand brand-mobile"><span class="brand-mark">PF</span>PUPFix</div>
  <h1><?= e($heading) ?></h1><?php if ($sub): ?><p class="muted"><?= e($sub) ?></p><?php endif;
  foreach (flashes() as [$type, $msg]): ?><div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div><?php endforeach;
}
function auth_bottom(): void { ?></div></section><script src="<?= url('assets/js/app.js') ?>?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script></body></html><?php }
function pw_field(string $id, string $label, string $autocomplete, ?string $name = null): void { $name = $name ?? $id; ?>
  <label for="<?= $id ?>"><?= e($label) ?></label>
  <div class="pw"><input type="password" id="<?= $id ?>" name="<?= $name ?>" autocomplete="<?= $autocomplete ?>" required>
  <button type="button" class="pw-btn" data-toggle-pw="<?= $id ?>">Show</button></div>
<?php }
function show_errors(array $errors): void { foreach ($errors as $m) echo '<div class="alert alert-error">' . e($m) . '</div>'; }
