<?php
/** Streams a broken chair's evidence photo to an administrator. */
require_once __DIR__ . '/includes/bootstrap.php';
require_login('admin');
$row = q('SELECT photo FROM broken_chairs WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
$path = $row ? UPLOAD_DIR . basename($row['photo']) : '';
if (!$row || !$row['photo'] || !is_file($path)) { http_response_code(404); exit('Image not found.'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
