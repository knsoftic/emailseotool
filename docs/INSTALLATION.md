# Installation & Requirements

## A. What the web app needs (Phases 1–2)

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
| `MAIL_SERVER_CONNECTED` | `false` until Postfix + Dovecot are installed (Phase 4). Only controls the notices in the panel. |
| `OPENSSL_CONFIG_PATH` | Windows/XAMPP only, if creating a domain fails with an OpenSSL error: `C:/xampp/php/extras/ssl/openssl.cnf`. |

Run `php artisan config:clear` after changing `.env` on the server.

### Adding a mail domain (Phase 2)
1. Admin panel → **Domains → Add Domain** (e.g. `hunario.com`). A 2048-bit DKIM key is created.
2. The domain page lists the exact records: **MX**, **A** for the mail host, **SPF**, **DKIM**, **DMARC**
   and the **PTR** (reverse DNS, set at your VPS provider). Add them at your DNS provider.
3. Click **Check DNS**. Each check shows what was found. SSL passes only once the mail server
   answers on port 993 (Phase 4).
4. DNS is also re-checked daily at 03:00 by `php artisan domains:check-dns`, which needs this cron entry
   (aaPanel → Cron, or `crontab -e` for the `www` user; use your site's PHP version in the path):
   ```
   * * * * * cd /www/wwwroot/hunario.com && /www/server/php/82/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
5. **Email Accounts → Create Mailbox**: pick the user, name and domain. Leave the password empty to
   generate one; it is shown once and stored only as a `{SHA512-CRYPT}` hash, the format Dovecot reads.
   A user's mailbox quotas together cannot exceed the user's storage limit.

## B. What the mail server (Phase 4 onwards) will need

Sending and receiving real email needs more than a web host. Please check these
**before Phase 4**:

| # | Requirement | Why | How to check / get it |
|---|---|---|---|
| 1 | **VPS with root access** (Ubuntu 22.04/24.04 or Debian 12), 2 GB+ RAM | Postfix, Dovecot and Rspamd run on it | Shared hosting will not work |
| 2 | **Port 25 open, in and out** | Port 25 in = receive mail; port 25 out = deliver to Gmail etc. | Many providers block it by default (AWS, Google Cloud, Azure, DigitalOcean, new Vultr/Hetzner accounts). Ask support to open it |
| 3 | Ports **587, 465, 993** open | Authenticated sending and IMAP | aaPanel → Security, plus the provider's cloud firewall |
| 4 | **Static IPv4, not blacklisted** | Blacklisted IPs land in spam | Check the IP on mxtoolbox.com/blacklists |
| 5 | **PTR / reverse DNS** set to `mail.<domain>` | Gmail/Outlook reject mail from IPs without matching PTR | Set it in the VPS provider's panel (not in DNS) |
| 6 | **DNS access** for every domain | MX, SPF, DKIM, DMARC, `mail.` A record | The app will show the exact records to add per domain |
| 7 | **SSL certificate** for `mail.<domain>` | TLS for IMAP/SMTP | Let's Encrypt (installed in Phase 4) |
| 8 | Do **not** install aaPanel's own "Mail Server" plugin on this server | It would fight with our Postfix/Dovecot config | — |
| 9 | **Supervisor** + **cron** | Queue worker and scheduler | aaPanel App Store → Supervisor manager; aaPanel → Cron |

Packages Phase 4 will install: `postfix postfix-mysql dovecot-core dovecot-imapd
dovecot-lmtpd dovecot-mysql rspamd redis-server certbot`.

**If port 25 outbound stays blocked:** outgoing mail can go through an SMTP relay service
(e.g. Amazon SES, Mailgun, Brevo). That is a paid third-party service and is optional.
Receiving mail still needs port 25 inbound on the server.
