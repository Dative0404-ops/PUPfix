John Rafhael R. Roxas
BSIT 3-1

# PUPFix – Repair Request and Maintenance Management System

HTML, CSS, JavaScript, PHP (PDO) and MySQL. Runs locally on XAMPP.

## 1. Install on XAMPP

1. Install XAMPP (PHP 8.0 or newer) and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this whole `pupfix` folder into `C:\xampp\htdocs\` so you have `C:\xampp\htdocs\pupfix\`.
3. Open **http://localhost/phpmyadmin**, click **Import**, choose `database/pupfix.sql` and click **Import**.
   This creates the `pupfix` database, all tables and the six default categories.
4. Check `config/config.php`. The defaults (user `root`, empty password, `BASE_URL` = `/pupfix`) match a fresh XAMPP.
   If you named the folder differently, change `BASE_URL` to match.
5. Open **http://localhost/pupfix/setup.php** and create the administrator account (name, email, password).
   The page locks itself once an admin exists. Delete `setup.php` afterwards.
6. Sign in at **http://localhost/pupfix/login.php?as=admin** (admin) or **http://localhost/pupfix/login.php** (users).

If uploads fail, make sure the `uploads/` folder is writable (it is by default on XAMPP for Windows).

**Photo size (40 MB each, up to 5 per request):** the project's `.htaccess` raises PHP's limits automatically. If you still get a "larger than the server allows" message, open `C:\xampp\php\php.ini`, set `upload_max_filesize = 40M` and `post_max_size = 210M`, then restart Apache.

### Upgrading an existing install (settings and forgot password)
Import `database/update_v2.sql` once in phpMyAdmin (database `pupfix` > Import). Fresh installs already get these tables from `pupfix.sql`.

## 2. Settings and forgot password

- **Settings** (sidebar, both users and admins): profile photo, phone and bio; change name (once every 90 days, recorded in `profile_changes` and `users.name_changed_at`); change email (asks for your password); change password; delete account (asks for your password and the word DELETE; the only administrator cannot delete themselves).
- **Forgot password** (link on the sign-in page): creates a one-hour, single-use reset link. Only a hash of the token is stored. Limited to 3 requests per hour per account.
- **Email delivery:** XAMPP cannot send email by default, so `MAIL_DRIVER` is `'dev'` and the reset link is shown on screen. That is for local testing only. For real emails, set `MAIL_DRIVER` to `'smtp'` in `config/config.php` and fill in the SMTP values. For Gmail, turn on 2-step verification, create an App Password, and use it as `SMTP_PASS`. Set `APP_URL` to the address people use to open the site.

## 2b. Student number check

Registration requires a PUP student number in the format printed on the ID (`2024-00000-CL-0`: year, five digits, campus code, check digit). Each number can be used by one account, and it is shown to admins in Users.

A format check alone cannot prove someone is enrolled, because anyone can type a number that looks right. To change who may register, sign in as admin, open **Student IDs** and paste or upload the list (one number per line). Registration also checks that the name typed matches the name on the list for that number (ignoring capitals, accents, punctuation and middle initials). Registration is strict: a number that is not on the list is rejected, and with an empty list nobody can register. The class list is preloaded by `pupfix.sql` (existing installs: import `database/update_v5.sql` once after `update_v3.sql`). Accounts created before this feature can add their number once under Settings > Profile.

For an existing install, import `database/update_v3.sql` once in phpMyAdmin.

## 2c. Repairman accounts

1. Import `database/update_v6.sql` once (existing installs).
2. As admin open **Technicians**. Add a technician with a login email and temporary password, or press **Create login** on an existing one. **Reset password** sets a new temporary password.
3. The repairman signs in at `login.php?as=repairman` and should change the password in Settings.
4. The admin assigns a request to the technician (Repair requests > Manage). The repairman is notified and sees it under **My jobs**.
5. The repairman opens the job and sends an update (In Progress or Completed, with a note). It stays **pending**: the requester does not see it yet.
6. The admin sees it on the dashboard and on the request page and chooses **Confirm and apply** (status changes, history entry added, requester notified) or **Return to repairman** with a reason.

Repairman accounts cannot register themselves and can only see jobs assigned to them. Deactivating a technician also blocks their sign-in.

## 3. Folder structure

| Path | Purpose |
|---|---|
| `config/config.php` | Database and app settings |
| `database/pupfix.sql` | Schema and default categories |
| `includes/` | `bootstrap.php` (DB, sessions, CSRF, auth, helpers), layout files |
| `user/` | Dashboard, new request, my requests, tracking, appointments |
| `admin/` | Dashboard, requests, appointments, users, categories, technicians |
| `assets/` | `css/style.css`, `js/app.js` |
| `uploads/` | Uploaded photos (blocked from direct web access, served by `image.php` after a permission check) |
| `login.php`, `register.php`, `logout.php`, `setup.php`, `notifications.php`, `slots.php`, `image.php` | Shared pages and endpoints |

## 4. Testing checklist

1. **Register** a user at `register.php`. Try a weak password and a duplicate email to see validation.
2. **Admin setup**: add a technician (Technicians) and review the categories (Services & categories).
3. As the user, open **New repair request**, fill the form, attach one or two photos and submit.
   Try a `.txt` file renamed to `.jpg` or an image over 40 MB: it must be rejected.
4. The tracking page shows the timeline. In another browser (or a private window) sign in as admin: the bell shows a new-request notification.
5. Admin → **Repair requests**: search, filter and sort; open the request and test Approve, Scheduled (needs a date), In Progress, Completed. Reject needs remarks.
   Each change adds a history entry and notifies the user (check the bell, mark as read, "Mark all as read").
6. As the user, book an **appointment** (weekdays only, tomorrow or later). As admin, approve it, reschedule it and reject another one. Book the same date and slot with a second user: the slot shows as taken.
7. As the user, cancel an upcoming appointment (allowed until the day before).
8. Admin → **Users**: search, deactivate a user (they can no longer sign in), reactivate, view their request history.
9. Admin → **Services & categories**: add, edit and delete an empty category. A category with requests cannot be deleted.
10. Security checks: while signed in as a user, open `/pupfix/admin/dashboard.php` (redirected with an error); open another user's `track.php?id=` (not found); sign out and open any page (redirected to sign in).

## 5. Security notes

Passwords use `password_hash`. All queries use PDO prepared statements. Forms carry CSRF tokens. Sessions are regenerated on sign-in, use HttpOnly and SameSite cookies, and expire after 30 minutes of inactivity. Sign-in locks for a minute after five failed attempts. Uploads are checked by real MIME type and size, renamed randomly, stored outside public access and served only to the owner or an admin. All output is HTML-escaped. Every admin page checks the admin role on the server.

## 6. Notes

- Charts on the dashboards are drawn with CSS so the system works offline.
- Appointment slots: 8 AM to 4 PM hourly with a lunch break at 12 PM, Monday to Friday. Edit `SLOTS` in `includes/bootstrap.php` to change them.
- Timezone is Asia/Manila (set in `includes/bootstrap.php`).

## 7. Theme

The look follows PUP's maroon-and-gold identity: deep maroon backgrounds (sidebar, sign-in panel, banners), white cards, and gold as an accent only. Headings use Cinzel, a free typeface in the style of Trajan, which PUP uses for its logotype. Colors are CSS variables at the top of `assets/css/style.css` (`--maroon`, `--brand`, `--gold`...), so they are easy to adjust.

The official PUP logo is not included. It is a PUP trademark with strict usage rules, so only add it with the university's or your instructor's permission and the required attribution.

The dashboards use a slim icon rail (hover an icon for its name), stat cards, gradient panels, a weekly bar chart and a status donut. The charts are plain CSS and read live data from the database; no chart library or internet connection is needed for them.
