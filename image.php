<?php
/** Streams an uploaded image only to the request's owner or an admin. */
require_once __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$row = q('SELECT i.filename, r.user_id, r.technician_id FROM request_images i JOIN repair_requests r ON r.id = i.request_id WHERE i.id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
$path = $row ? UPLOAD_DIR . basename($row['filename']) : '';
$allowed = $row && ($u['role'] === 'admin' || (int)$row['user_id'] === (int)$u['id'] || ($u['role'] === 'technician' && $row['technician_id'] && (int)$row['technician_id'] === (int)technician_id_for($u)));
if (!$allowed || !is_file($path)) { http_response_code(404); exit('Image not found.'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
