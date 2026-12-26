# DEO Tools — Email Hosting, Management & Marketing Platform (Laravel 12)

Built phase by phase.

- **Phase 1 (done):** two separate panels, authentication, Bootstrap 5 UI with light/dark theme.
- **Phase 2 (done):** admin dashboard with real statistics and charts, full user management, domains with DNS checks and DKIM keys, email accounts (mailboxes) with quotas.
- **Phase 3 (done):** user panel: dashboard, own mailboxes with mail-app settings, mailbox password change, storage and limits, profile, theme and timezone.
- **Phase 4 (done):** mail server: Postfix (SMTP 25/587/465), Dovecot (IMAP 993), Rspamd (spam, DKIM signing), Let's Encrypt, daily sending limit enforced by Postfix, real delivery results in the email log, mailbox sizes and unread counts, Mail Server status page. Installed by `deploy/mailserver-install.sh`.
- **Phase 5 (done):** webmail in the user panel: Inbox, Drafts, Sent, Archive, Spam, Trash, Starred and own folders; compose with a rich text editor, Cc / Bcc and attachments; reply, reply all, forward with the earlier conversation; drafts; star, archive, move, delete, mark unread; search by sender, subject, text and dates; new-mail notice; delivery result of each sent email. Read live over IMAP, sent through Postfix with its real answer.

- Architecture, database plan and phases: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Local setup, aaPanel deploy and mail-server requirements: [docs/INSTALLATION.md](docs/INSTALLATION.md)

## Two panels

| Panel | URL | Login table | Who |
|---|---|---|---|
| Admin panel | `/admin/login` | `admins` | Platform admins |
| User panel | `/login` | `users` | Customers created by an admin |

- **No public registration.** Only an admin creates users.
- Each panel has its own login session: an admin account cannot open the user panel and a user cannot open `/admin`.
- **Login as user:** an admin can open the user panel as any active user (Users list or details page → "Login as user"). A bar at the top shows it with a "Back to admin" button; the admin stays logged in to `/admin`, the user's last login and their own logged-in devices are not touched, and each use is written to the Laravel log. It ends when the admin goes back, logs out or is deactivated. Suspended or expired users cannot be opened.
- Login: "remember me", 5 attempts per minute per email + IP.
- Suspended accounts cannot log in; if suspended while logged in, they are logged out on the next request.
- Admin dashboard: users (total / active / suspended / expired), mailboxes, emails sent / received (total and today), failed emails, bounce rate, storage used and free disk, email traffic chart (14 days), delivery statistics, new users per month, mailboxes per domain.
- Users: username, phone, storage limit, daily sending limit, account expiry; details page with storage and sending usage; suspend / activate; reset password (generated, shown once); search and status filter (active / suspended / expired). Expired accounts cannot log in.
- Domains: add a domain (a 2048-bit DKIM key is created, private key encrypted), DNS guide with the exact MX / A / SPF / DKIM / DMARC / PTR records, live DNS + SSL check (`php artisan domains:check-dns`, also daily), verified status.
- Email Queue (admin): emails waiting to leave the server, whether outgoing port 25 is open, and the sending speed (1 to 5 a minute), which the admin can change. A progress bar counts down to the next email (or, while the port is closed, to the next test), with the last tries and the emails sent per hour. While the provider keeps port 25 closed the line pauses by itself and goes on once it opens.
- Email accounts: create mailboxes for a user on an active domain, generated password shown once and stored as a Dovecot `{SHA512-CRYPT}` hash, quota (all of a user's quotas fit inside their storage limit), IMAP / SMTP access switches, enable / disable, reset password, delete.
- Mail server: Postfix and Dovecot read the `domains`, `email_accounts` and `users` tables directly, so a mailbox works the moment it is created and stops when it, its domain or its user is disabled or expired. The daily sending limit is enforced for every mail sent from a mail app; refused mail gets a clear message. Admin → **Mail Server** shows live health checks and every sent / received / bounced / refused email with the real server answer. User dashboard shows unread emails per mailbox.
- User panel: dashboard (own mailboxes, emails sent / received, storage, daily sending use, previous login, warnings for a nearly full mailbox, the sending limit and account expiry); My Email Accounts with the IMAP / SMTP settings for mail apps and a mailbox password change (needs the login password); storage page with the quota of each mailbox; profile (name, login email, phone) and preferences (theme saved to the account, timezone for all dates). A user only ever sees their own mailboxes.
- Webmail (`/mail`): every mailbox of the user, switched at the top. The mail is read live from Dovecot over IMAP and sent through Postfix submission, both with the Dovecot master login, so nothing is stored twice. After sending, the page shows Postfix's own answer ("250 2.0.0 Ok: queued as …"); when Postfix refuses or does not answer, its message is shown and the email waits in Drafts. Received HTML is cleaned and shown without scripts, and pictures from the internet load only when the user asks. Every page checks for new mail once a minute (toast + count in the menu).
- Both panels: change own password, light / dark theme, works on mobile.

## Setup (XAMPP MySQL)
1. Start **MySQL** in the XAMPP Control Panel.
2. Create the database (or use phpMyAdmin):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE deo_tools CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
3. Install and configure:
   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
4. In `.env`, check the database settings and set `ADMIN_PASSWORD`:
   ```
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=deo_tools
   DB_USERNAME=root
   DB_PASSWORD=
   ```
5. Create the tables and the first admin:
   ```powershell
   php artisan migrate --seed
   ```

No `npm` build is needed: Bootstrap 5.3 and Bootstrap Icons are in `public/vendor`.

## Run it
```powershell
php artisan serve
```
- Admin panel: http://localhost:8000/admin/login
- User panel: http://localhost:8000/login

With XAMPP Apache instead: http://localhost/deo%20tools/public

## First admin
`php artisan db:seed` creates the first admin (in the `admins` table) from these `.env` values:
```
ADMIN_NAME="Admin"
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=...
```
If `ADMIN_PASSWORD` is empty, the seeder generates one and prints it. If the admin already exists, it is skipped.

Upgrading from the first version: `php artisan migrate` moves existing admin accounts from `users` into `admins` (same password) and removes the old `users.role` column.

## Deploy (aaPanel)
`deploy/aapanel-deploy.sh` installs or updates the site on aaPanel. It asks for the database name, user and password (you create the database in aaPanel first), runs the migrations and creates the first admin. Details in [docs/INSTALLATION.md](docs/INSTALLATION.md).

## Tests
```powershell
php artisan test
```
Tests use an in-memory SQLite database (see `phpunit.xml`), so they never touch the MySQL data.
Webmail tests use an in-memory mailbox (`tests/Support/FakeMailStore.php`); `tests/Feature/Webmail/ImapMailStoreTest.php` also checks the real IMAP/SMTP code against a test mail server ([GreenMail](https://greenmail-mail-test.github.io/greenmail/), IMAPS 3993 + SMTP 3025) and is skipped when none is running.

## Main files
- `routes/web.php` — user panel, `routes/admin.php` — admin panel (prefix `/admin`)
- `bootstrap/app.php` — loads the admin routes, guest / logged-in redirects per panel
- `config/auth.php` — guards `web` (users) and `admin` (admins)
- `app/Http/Controllers/Admin/` — admin login, dashboard, users, password
- `app/Http/Controllers/User/` — user login, dashboard, email accounts, storage, profile, password, webmail (`WebmailController`, `ComposeController`, `WebmailFolderController`)
- `app/Services/Webmail/` — IMAP mailbox (`ImapMailStore`), sending (`MailSender`), HTML cleaning; `config/webmail.php`
- `resources/views/user/mail/` — webmail pages; `public/js/webmail.js` (lists, new-mail notice), `public/js/compose.js` (editor)
- `app/Http/Middleware/EnsureAccountIsActive.php` — logs out suspended accounts (`active`, `active:admin`)
- `resources/views/layouts/` — `admin`, `user` and `auth` layouts; `public/css/app.css`, `public/js/app.js`
