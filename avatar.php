<?php
/** Streams a profile photo to its owner (or to an admin). */
require_once __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$id = (int)($_GET['id'] ?? $u['id']);
$file = ($id === (int)$u['id'] || $u['role'] === 'admin') ? q('SELECT avatar FROM users WHERE id = ?', [$id])->fetchColumn() : false;
$path = $file ? UPLOAD_DIR . 'avatars/' . basename($file) : '';
if (!$file || !is_file($path)) { http_response_code(404); exit; }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
