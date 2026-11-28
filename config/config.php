<?php
// PUPFix configuration. Adjust to match your XAMPP setup.
define('DB_HOST', 'localhost');
define('DB_NAME', 'pupfix');
define('DB_USER', 'root');
define('DB_PASS', '');          // XAMPP's default root password is empty
define('BASE_URL', '/pupfix');  // folder name inside htdocs ('' if served from the web root)
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/');
define('MAX_UPLOAD_BYTES', 40 * 1024 * 1024); // 40 MB per image
define('MAX_IMAGES', 5);

// ---- Forgot-password email ----
// 'dev'  = no email is sent; the reset link is shown on screen (fine for local testing only).
// 'smtp' = real email through an SMTP server (e.g. Gmail with an App Password). Set the values below.
define('MAIL_DRIVER', 'dev');
define('APP_URL', 'http://localhost/pupfix'); // used for links inside emails
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);                     // 587 = STARTTLS, 465 = SSL
define('SMTP_USER', '');                      // e.g. yourname@gmail.com
define('SMTP_PASS', '');                      // Gmail App Password (not your normal password)
define('MAIL_FROM', 'no-reply@pupfix.local');
define('MAIL_FROM_NAME', 'PUPFix');
