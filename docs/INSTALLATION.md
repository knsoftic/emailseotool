# Installation & Requirements

## A. What Phase 1 needs (the web app)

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
3. Run the one-command deploy from `deploy/aapanel-deploy.sh` (wrapped in
   `cat > /root/deploy-hunario.sh <<'HUNARIO_DEPLOY_EOF' && bash /root/deploy-hunario.sh … HUNARIO_DEPLOY_EOF`).
   It asks for the database details and the admin login.
4. Updates later: `bash /root/deploy-hunario.sh` (press Enter to keep saved values).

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
