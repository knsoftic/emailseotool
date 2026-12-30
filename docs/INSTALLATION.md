# Installation & Requirements

## A. What the web app needs (Phases 1–3)

| Item | Version |
|---|---|
| PHP | 8.2 or newer, extensions: pdo_mysql, mbstring, openssl, tokenizer, ctype, fileinfo |
| Database | MySQL 5.7+/8.x or MariaDB 10.4+ |
| Composer | 2.x |
| Web server | Nginx (production) or `php artisan serve` (local) |

No Node.js build is needed: Bootstrap 5 and Bootstrap Icons are served from `public/vendor/`.

### Local (XAMPP, Windows)
1. Start **MySQL** in the XAMPP Control Panel.
2. Create the database:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE deo_tools CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
3. Install:
   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
4. In `.env` set the `DB_*` values and `ADMIN_EMAIL` / `ADMIN_PASSWORD` (first admin).
5. Create tables and the first admin:
   ```powershell
   php artisan migrate --seed
   ```
6. Run: `php artisan serve`, then open
   - Admin panel: http://localhost:8000/admin/login
   - User panel: http://localhost:8000/login

### Server (aaPanel)
1. aaPanel → Databases → **Add database** (note the name, username, password).
2. aaPanel → Website → **Add site** with PHP 8.2+.
3. Run the deploy script as root:
   ```bash
   curl -fsSL https://raw.githubusercontent.com/knsoftic/emailseotool/main/deploy/aapanel-deploy.sh -o /root/deploy-hunario.sh && bash /root/deploy-hunario.sh
   ```
   It asks for the database details and the admin login, and sets `MAIL_SERVER_HOSTNAME`
   (mail.<domain>) and `MAIL_SERVER_IP` (detected) in `.env` when they are missing.
4. Updates later: `bash /root/deploy-hunario.sh` (press Enter to keep saved values).

### Mail settings in `.env` (used by the admin panel)

| Key | Meaning |
|---|---|
| `MAIL_SERVER_HOSTNAME` | Host name of the mail server, e.g. `mail.hunario.com`. New domains point their MX here. |
| `MAIL_SERVER_IP` | Public IPv4 of the server. Shown in the DNS guide (A record, SPF, PTR) and used by the DNS check. |
| `MAIL_SERVER_CONNECTED` | `false` until the mail server is installed (part B sets it to `true`). Until then deleting a mailbox does not touch the server and the panels show a notice. |
| `OPENSSL_CONFIG_PATH` | Windows/XAMPP only, if creating a domain fails with an OpenSSL error: `C:/xampp/php/extras/ssl/openssl.cnf`. |

Run `php artisan config:clear` after changing `.env` on the server.

### Adding a mail domain (Phase 2)
1. Admin panel → **Domains → Add Domain** (e.g. `hunario.com`). A 2048-bit DKIM key is created.
2. The domain page lists the exact records: **MX**, **A** for the mail host, **SPF**, **DKIM**, **DMARC**
   and the **PTR** (reverse DNS, set at your VPS provider). Add them at your DNS provider.
3. Click **Check DNS**. Each check shows what was found. SSL passes only once the mail server
   answers on port 993 (Phase 4).
4. DNS is also re-checked daily at 03:00 by `php artisan domains:check-dns`, which needs the scheduler
   cron for the `www` user (the mail server script in part B adds it; see B4).
5. **Email Accounts → Create Mailbox**: pick the user, name and domain. Leave the password empty to
   generate one; it is shown once and stored only as a `{SHA512-CRYPT}` hash, the format Dovecot reads.
   A user's mailbox quotas together cannot exceed the user's storage limit.

## B. Mail server (Phase 4)

Postfix (SMTP), Dovecot (IMAP) and Rspamd (spam filter, DKIM signing) run on the same
VPS as the app and read its database directly. One script installs and configures them.

### B1. Requirements (check these first)

| # | Requirement | Why | How to check / get it |
|---|---|---|---|
| 1 | **VPS with root access**, Ubuntu 22.04/24.04/26.04 or Debian 12 (Dovecot 2.3 or 2.4), 2 GB+ RAM | Postfix, Dovecot and Rspamd run on it | Shared hosting will not work |
| 2 | **Port 25 open, in and out** | Port 25 in = receive mail; port 25 out = deliver to Gmail etc. | Many providers block it by default. The script tests outbound 25 and warns. Ask support to open it |
| 3 | Ports **25, 465, 587, 993** open in every firewall | Receiving, mail apps (sending and IMAP) | The script opens them in ufw/firewalld. **Hostinger:** also hPanel → VPS → Security → Firewall (allow the four TCP ports, or have no firewall rules) |
| 4 | **Static IPv4, not blacklisted** | Blacklisted IPs land in spam | Check the IP on mxtoolbox.com/blacklists |
| 5 | **PTR / reverse DNS** = `mail.<domain>` | Gmail/Outlook reject mail from IPs without a matching PTR | Set it at the VPS provider, not in DNS. **Hostinger:** hPanel → VPS → Settings → IP address → PTR record |
| 6 | **A record** `mail.<domain>` → server IP | Mail host name, SSL certificate | At your DNS provider |
| 7 | MySQL 5.7 / 8.x or MariaDB; the app's database user must be able to log in over `127.0.0.1` (the deploy script tries that first) | Postfix and Dovecot log in to MySQL with it | aaPanel → Databases |
| 8 | aaPanel's own "Mail Server" plugin must be **uninstalled before** running the script | It would fight with this setup, and uninstalling it later can remove Postfix and Dovecot. The script stops while it is installed | aaPanel → App Store → Installed → Mail Server → Uninstall |

Packages the script installs: `postfix postfix-mysql dovecot-core dovecot-imapd dovecot-lmtpd
dovecot-mysql dovecot-sieve rspamd certbot rsyslog logrotate cron`, all from the Ubuntu/Debian
repositories. No Redis is needed. Free software only; no paid service.

**If port 25 outbound stays blocked:** outgoing mail can go through an SMTP relay service
(e.g. Amazon SES, Mailgun, Brevo). That is a paid third-party service and is optional.
Receiving mail still needs port 25 inbound on the server.

### B2. Install

1. If aaPanel's Mail Server plugin is installed, uninstall it (B1, row 8). Then update the app
   (it brings the install script and the Phase 4 tables):
   ```bash
   bash /root/deploy-hunario.sh
   ```
2. Run the mail server script as root:
   ```bash
   bash /www/wwwroot/hunario.com/deploy/mailserver-install.sh
   ```
   It only asks for an optional email for certificate expiry warnings; no MySQL root password is
   needed. Then it:
   - checks that `mail.<domain>` points to this server, that no other program uses the mail ports,
     and whether outbound port 25 is open;
   - lets Postfix and Dovecot log in to MySQL with the app's own database user from `.env`
     (over 127.0.0.1) and tests that login; their config files are readable only by root and the
     mail services;
   - gets a Let's Encrypt certificate for `mail.<domain>` (renewals reload Postfix and Dovecot);
   - configures Postfix, Dovecot, Rspamd, the mail log for the app and the firewall;
   - writes the `.env` keys below, adds the scheduler cron for the `www` user, and starts everything.

   It ends with **MAIL SERVER OK**, or with the part that failed and its log lines.
3. Admin panel → **Domains → your domain**: add the DKIM, SPF and DMARC records shown there
   at your DNS provider, then **Check DNS**.
4. Admin panel → **Mail Server**: every check should be green within a few minutes.
5. Test: create a mailbox, add it to a mail app (Thunderbird, Outlook, phone) with the settings from
   the user panel, send a mail to Gmail and reply to it.

The script is safe to run again (e.g. after a server change): it rewrites only its own config files
and keeps all mail. The original configs are kept as `*.before-hunario`.

### B3. How it works

| Part | Setting |
|---|---|
| Incoming | Port 25. Only active mailboxes of active domains whose user is active and not expired exist. Rspamd scores each mail: score 6+ goes to the **Spam** folder, 15+ is refused |
| Mail apps | IMAP 993 (SSL), SMTP 587 (STARTTLS) or 465 (SSL); username = full email address. A mailbox may only send as its own address. The **IMAP access** / **SMTP access** switches are enforced |
| Daily sending limit | Postfix asks the app about every mail (`php artisan mail:policy`). Each recipient counts; over the limit the mail is refused with a clear message. All of a user's mailboxes share the user's limit |
| DKIM | Outgoing mail is signed with the domain's key from the admin panel (`mail:sync-dkim` copies the keys to `/var/lib/hunario-dkim` for Rspamd every minute) |
| Statistics | Postfix logs to `/var/log/hunario-mail.log`; `mail:import-log` (every minute) turns it into the email log: sent, received, bounced, refused, with the real server answer |
| Mailbox sizes | `mail:sync-usage` (every 5 minutes) reads size, inbox and unread counts from Dovecot's API (`127.0.0.1:8095`, key in `.env`) |
| Deleting | Deleting a mailbox or user first deletes its mail on the server; if the server cannot be reached, nothing is deleted |
| Mail storage | `/var/vmail/<domain>/<mailbox>/Maildir`, quota per mailbox |

### B4. `.env` keys written by the script

| Key | Meaning |
|---|---|
| `MAIL_SERVER_CONNECTED` | `true` once the script has finished |
| `MAIL_LOG_FILE` | Postfix log the app reads |
| `MAIL_DKIM_KEY_PATH` | Folder for the DKIM keys Rspamd signs with |
| `DOVEADM_API_URL`, `DOVEADM_API_KEY` | Dovecot API (mailbox sizes, deleting mail) |
| `MAIL_IMAP_MASTER_USER`, `MAIL_IMAP_MASTER_PASSWORD` | Dovecot master login for the webmail (Phase 5) |

The scheduler must run as `www`. The script adds this cron for `www`; if you added a
`schedule:run` cron in aaPanel → Cron earlier, delete it (aaPanel runs it as root):
```
* * * * * cd /www/wwwroot/hunario.com && /www/server/php/82/bin/php -d disable_functions= artisan schedule:run >> /dev/null 2>&1
```

### B5. Troubleshooting

| Problem | Look at |
|---|---|
| A check is red on the Mail Server page | The check's text; `systemctl status postfix dovecot rspamd` |
| Mail does not arrive / is not sent | `tail -f /var/log/hunario-mail.log`, `journalctl -u dovecot -n 50` |
| Mail app login fails | `journalctl -u dovecot -n 50` (shows why: wrong password, IMAP/SMTP access off, user suspended) |
| Gmail puts mail in spam | DNS check (SPF, DKIM, DMARC all green), PTR, blacklists |
| Sent mail stays "queued" | Outbound port 25 is blocked: `mailq` shows the reason |

### B6. Email queue: speed and port 25

`mailserver-install.sh` also runs `deploy/mail-queue-install.sh`. On a server that already runs,
start it once by itself as root, and again after an update that changes `deploy/mail-queue-agent.py`:
```
bash /www/wwwroot/hunario.com/deploy/mail-queue-install.sh
```

Admin panel → **Email Queue** then shows the waiting emails, the state of outgoing port 25 and the
sending speed, and the admin can change the speed. Behind it, `/usr/local/sbin/hunario-mail-queue`
runs as root, started every minute by `/etc/cron.d/hunario-mail-queue`, and reports every ten seconds:

| Part | How |
|---|---|
| Speed | 1 to 5 emails a minute for the whole server (Hostinger allows a VPS 5). Postfix waits 60 / speed seconds between two emails (`smtp_transport_rate_delay`) and makes one connection per email (`smtp_mx_address_limit = 1`) |
| Port 25 closed | After 3 connections in a row without an answer the line pauses (`defer_transports = smtp`). Port 25 is tested with one connection after 15 minutes (30 after several tests) and the line goes on when it is open. Emails stay in the queue |
| Pausing by hand | `postconf -e defer_transports=smtp && postfix reload`; the program leaves that alone. Go on: `postconf -X defer_transports && postfix reload && postqueue -f` |
| Next tries | Postfix writes on the file of each deferred email when it may be tried again, goes through them every `queue_run_delay`, and leaves the pause of the chosen speed before every try. The program adds these up, so the page shows about when each email goes |
| "Check now" | Tests port 25 with one connection within some seconds, at most once a minute (each test counts for the provider). A paused line goes on when the test gets an answer |
| "Restart mail server" | `postfix check`, then `systemctl restart postfix`, at most every 5 minutes; with port 25 open the waiting emails are tried again. With a mistake in the settings it does not restart |
| Files | `storage/app/private/mail-queue/status.json` (figures for the panel), `wanted.json` (the chosen speed) and `ask.json` (the last button pressed) |
| Messages | `journalctl -t hunario-mail-queue` |

Postfix gives up on an email after 5 days in the queue and returns it to the sender.

## C. Webmail (Phase 5)

The webmail needs nothing new on the mail server: it uses the Dovecot master login the
Phase 4 script set up (`MAIL_IMAP_MASTER_*` in `.env`) and connects on the server itself
(IMAP 127.0.0.1:993, SMTP 127.0.0.1:587). Deploying the app (`git pull`,
`composer install --no-dev`) brings the two new libraries (directorytree/imapengine,
symfony/html-sanitizer); the editor (Quill) is in `public/vendor/quill`.

### C1. Check these on the server

| Item | Needed | Where (aaPanel) |
|---|---|---|
| PHP extensions | `openssl`, `mbstring`, `dom` (normally on) | App Store → PHP 8.x → Settings → Extensions |
| PHP function `stream_socket_client` | Not disabled (IMAP and SMTP use it; the webmail says so if it is) | PHP 8.x → Settings → Disabled functions |
| `upload_max_filesize` / `post_max_size` | At least `20M` / `30M` (attachments: 18 MB per email) | PHP 8.x → Settings → Configuration (aaPanel's 50M default is fine) |
| `max_file_uploads` | At least `10` | same |
| nginx `client_max_body_size` | At least `30m` | Website → Config (aaPanel's 50m default is fine) |
| Scheduler cron for `www` | Running (delivery results in Sent come from `mail:import-log`) | Admin → Mail Server shows "Mail log import" green |

### C2. Optional `.env` keys

Defaults fit the server the Phase 4 script built; set these only to change them.

| Key | Default | Meaning |
|---|---|---|
| `WEBMAIL_IMAP_HOST`, `WEBMAIL_IMAP_PORT`, `WEBMAIL_IMAP_ENCRYPTION` | `127.0.0.1`, `993`, `ssl` | Where the webmail reads mail |
| `WEBMAIL_SMTP_HOST`, `WEBMAIL_SMTP_PORT` | `127.0.0.1`, `587` | Where it sends (STARTTLS, master login) |
| `WEBMAIL_PER_PAGE` | `25` | Emails per list page |
| `WEBMAIL_ATTACHMENTS_MAX_MB` | `18` | All attachments of one email together |

### C3. Troubleshooting

| Problem | Look at |
|---|---|
| "The webmail opens once the mail server is connected" | `MAIL_SERVER_CONNECTED=true` and `MAIL_IMAP_MASTER_PASSWORD` set in `.env`, then `php artisan config:cache` |
| "The mail server refused the webmail login" | `doveadm auth test 'usman@hunario.com*webmail' '<MAIL_IMAP_MASTER_PASSWORD>'`; `journalctl -u dovecot -n 50` |
| "Sending is turned off for this mailbox" | Admin → Email Accounts → SMTP access |
| Sending shows another mail server refusal | The message is Postfix's own answer; `tail -f /var/log/hunario-mail.log` |
| "Content too large" when sending | `post_max_size` and nginx `client_max_body_size` (C1) |

## D. Plans (Phase 7)

No server setup or third-party service. Admin panel → **Plans**: a plan has a
storage limit, a daily sending limit and a length in days (or no end date).

- Give a plan on the user's page (**Give a plan or renew**), or choose one when
  adding a user. Its limits replace the user's limits and the account expiry
  moves to the end of the plan.
- The same plan again while it still runs is a renewal: the days are added to
  the current end date. After the end date the user cannot log in until a plan
  is given again (or the expiry is changed by hand).
- Editing a plan can also give the new limits to its users (tick the box).
  Deleting a plan leaves its users' limits and end dates as they are.
- Payments are not taken online; the plan's note can hold the price.

## E. Two-factor login (Phase 8)

No server setup: the codes are made on the phone and checked by the app (time
based, RFC 6238), so the **server clock must be right** (`timedatectl` should
show "System clock synchronized: yes").

- Users: sidebar → **Two-factor login**. Admins: the same in the admin panel.
  Scan the QR code with Google Authenticator, Microsoft Authenticator or a
  similar app, enter the code, and keep the 8 recovery codes.
- After the password, the login asks for the code. 5 wrong codes, or 5 minutes,
  and the login starts again. Each code works once; each recovery code once.
- A user who lost the phone and the recovery codes: admin panel → the user's
  page → Two-factor login → **Turn off**.
- An admin who lost them: on the server

  ```bash
  cd /www/wwwroot/hunario.com
  runuser -u www -- /www/server/php/84/bin/php -d disable_functions= artisan two-factor:off admin@example.com --admin
  ```

  (without `--admin` for a user).
