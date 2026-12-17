# Architecture — Email Hosting, Management & Marketing Platform

This document describes how the platform is built, how mail moves through it,
and the full database plan. Tables are created phase by phase; the "Phase"
column says when each one is added.

## 1. Big picture

```
                        HTTPS
  Browser  ───────────────────────►  Nginx ──► PHP-FPM ──► Laravel app
  (Admin panel /admin,                                       │
   User panel /)                                             ├── MySQL  (app data + mail lookups)
                                                             ├── IMAP 993 (Dovecot, master user)  read mailboxes
                                                             └── SMTP 587 (Postfix, SASL)          send mail
                                                             ▲
                         Laravel queue worker + scheduler ───┘  sending, campaigns, IMAP sync, stats

  Internet ──SMTP 25──► Postfix ──LMTP──► Dovecot ──► /var/vmail/<domain>/<user>/Maildir
                          │    ▲
                          │    └── MySQL maps: domains, email_accounts (who exists, quota)
                          └── Rspamd: spam filter, DKIM signing, SPF/DMARC checks
```

We use proven mail software (Postfix, Dovecot, Rspamd). The Laravel app never
speaks raw SMTP/IMAP protocol itself: it uses well-known libraries on top of them.

## 2. Components

| Component | Job |
|---|---|
| **Laravel 12 app** | Admin panel, user panel, webmail UI, marketing, REST API, limits, notifications |
| **MySQL / MariaDB** | One database. Postfix and Dovecot read `domains` and `email_accounts` directly, so a mailbox created in the admin panel exists on the mail server at once |
| **Postfix** | Receives mail for our domains on port 25 (MX), sends mail out, accepts authenticated submission on 587/465 |
| **Dovecot** | Stores mail (Maildir), serves IMAP 993, delivers via LMTP, does SASL auth for Postfix, enforces quota |
| **Rspamd** | Spam scoring, DKIM signing for outgoing mail, SPF/DKIM/DMARC checks on incoming mail |
| **Queue worker** | Laravel queue (`database` driver, no Redis needed) run by Supervisor: sends mail, campaign batches, IMAP sync |
| **Scheduler** | `php artisan schedule:run` every minute (cron): scheduled campaigns, daily-limit reset, DNS checks, expiry checks |

## 3. Two panels, two logins

| | Admin panel | User panel |
|---|---|---|
| URL | `/admin` (login `/admin/login`) | `/` (login `/login`) |
| Table | `admins` | `users` |
| Laravel guard | `admin` | `web` |
| Who | Super admin (platform owner) | Customers, e.g. "Usman" |

The two are fully separate: a user account can never open the admin panel, and
an admin login is not a user login. There is no public registration: only an
admin creates users.

## 4. Mail flows

### Incoming (Ali on Gmail writes to usman@hunerio.com)
1. Gmail looks up the MX record of `hunerio.com` → our server.
2. Postfix accepts the mail only if `usman@hunerio.com` exists and is active in `email_accounts` (MySQL map).
3. Rspamd checks SPF/DKIM/DMARC and spam score; spam goes to the Spam folder.
4. Postfix hands the mail to Dovecot (LMTP), which stores it in Usman's Maildir and checks quota.
5. The app's sync job (and the inbox page itself) reads new messages over IMAP, updates
   `email_messages`, and sends a "New email" notification.

### Outgoing (Usman sends from the webmail)
1. Usman writes the mail in Compose.
2. The app checks his daily sending limit and attachment rules.
3. The mail is sent through Postfix submission (587, authenticated, TLS); Rspamd signs it with DKIM.
4. The **real** SMTP answer is stored in `email_logs` (sent / failed + server response). No fake success.
5. A copy is saved to the Sent folder over IMAP.
6. Bounces that come back later are matched and the log is set to `bounced`.

### Where messages live
Dovecot's Maildir is the source of truth. The app keeps an index in
`email_messages` (sender, subject, preview, flags, dates) so lists, search and
statistics are fast. Message bodies and attachments are read from IMAP when opened,
so mail is never stored twice.

The webmail logs in to IMAP with a **Dovecot master user** (`usman@hunerio.com*webmail`),
so mailbox passwords never need to be stored in readable form.

### How the app and the mail server work together (Phase 4)

| Need | How |
|---|---|
| Who exists, passwords, IMAP/SMTP switches, suspended or expired users | Postfix and Dovecot query MySQL on every login and delivery: changes in the panel apply at once |
| Daily sending limit | Postfix asks `php artisan mail:policy` (Postfix policy protocol) at the end of each authenticated mail; it counts recipients in `mail_send_counters` and refuses over the limit |
| Real delivery results | Postfix log → `mail:import-log` (every minute) → `email_logs` (sent / bounced / queued / failed / received, with the remote server's answer) |
| Mailbox size, inbox and unread counts | Dovecot HTTP API on 127.0.0.1 → `mail:sync-usage` (every 5 minutes) |
| DKIM signing | `mail:sync-dkim` writes each domain's key to `/var/lib/hunario-dkim` for Rspamd |
| Deleting a mailbox / user | The app deletes the mail through the Dovecot API first; if that fails, nothing is deleted |
| Health | Admin panel → Mail Server: ports, Dovecot API, SSL, and when each job last ran |

## 5. Passwords and secrets
- Admin and user login passwords: bcrypt (Laravel `hashed` cast).
- Mailbox passwords: `SHA512-CRYPT` hash, the format Dovecot checks directly. Generated
  passwords are shown once and never stored in plain text.
- DKIM private keys: encrypted with the Laravel `APP_KEY`.
- Dovecot master user password and SMTP settings: only in `.env` and the server config.

## 6. Database structure

Laravel's own tables (`sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`,
`migrations`) are not listed. All foreign keys use `ON DELETE` rules shown below.

| # | Table | Key columns | Relations | Phase |
|---|---|---|---|---|
| 1 | `admins` | name, email (unique), password, role, is_active, last_login_at, last_login_ip | — | **1 (done)** |
| 2 | `users` | name, username (unique), email (unique), phone, password, is_active (off = suspended), storage_limit_mb, daily_send_limit, expires_at (expired = cannot log in), last_login_at, last_login_ip | has many `email_accounts`; later belongs to `subscriptions` | **1 + 2 (done)** |
| 3 | `domains` | name (unique), mail_host, is_active, mx_ok, spf_ok, dkim_ok, dmarc_ok, ssl_ok, dns_report (json), dkim_selector, dkim_public_key, dkim_private_key (encrypted), verified_at, last_checked_at | has many `email_accounts` | **2 (done)** |
| 4 | `email_accounts` | local_part, email (unique), password_hash (`{SHA512-CRYPT}`), quota_mb, used_bytes, inbox_messages, inbox_unread, is_active, imap_enabled, smtp_enabled, last_synced_at; unique (domain_id, local_part) | user (cascade), domain (restrict) | **2 (done)**, inbox counts **4 (done)** |
| 5 | `email_messages` | imap_uid, message_id, in_reply_to, thread_key, from_name, from_email, to/cc (json), subject, snippet, sent_at, is_read, is_starred, has_attachments, size_bytes; FULLTEXT(subject, snippet, from_name, from_email) | email_account (cascade), folder (cascade) | 5 |
| 6 | `email_folders` | name, imap_path, type (inbox/sent/drafts/spam/trash/starred/archive/custom), uidvalidity, last_uid, unread_count, total_count | email_account (cascade) | 5 |
| 7 | `email_attachments` | filename, mime_type, size_bytes, imap_part (incoming) or storage_path (drafts/outgoing) | email_message (cascade) | 5 |
| 8 | `contacts` | email, name, status (subscribed/unsubscribed/bounced), consent_at, consent_source, unsubscribe_token | user (cascade), contact_list (cascade) | 6 |
| 9 | `contact_lists` | name, description | user (cascade) | 6 |
| 10 | `campaigns` | name, sender_name, subject, html_body, status (draft/scheduled/sending/sent/failed), scheduled_at, sent_at | user (cascade), email_account (sender), contact_list | 6 |
| 11 | `campaign_logs` | status (queued/sent/bounced/failed), opened_at, clicked_at, unsubscribed_at, error | campaign (cascade), contact (cascade) | 6 |
| 12 | `subscriptions` (plans) | name, max_email_accounts, storage_mb, daily_send_limit, is_active | has many `users` | 7 |
| 13 | `notifications` | Laravel standard: type, notifiable, data (json), read_at | morph to admin/user | 4–5 |
| 14 | `email_logs` | queue_id (Postfix), direction (in/out), message_id, from_email, to_email, subject, status (queued/sent/failed/bounced/received), smtp_response; unique (queue_id, direction, to_email) | email_account (set null, so statistics survive a deleted mailbox) | **2 (table + dashboard)**, filled from the Postfix log **4 (done)** |
| 15 | `user_settings` | theme (system/light/dark), timezone; signature and notification choices come with Phases 5 and 4 | user (cascade, one-to-one) | **3 (theme, timezone)** |
| 16 | `audit_logs` | actor (admin/user), action, subject, ip, user_agent, meta (json) | morph to admin/user | 8 |
| 17 | `mail_send_counters` | day, sent (recipients counted by the Postfix policy service); unique (user_id, day) | user (cascade) | **4 (done)** |

Postfix and Dovecot log in with the app's database user (their config files are readable only by
root and the mail services) and only read, with SELECT queries: `domains` (name, is_active),
`email_accounts` (email, password_hash, quota_mb, is_active, imap_enabled, smtp_enabled) and
`users` (id, is_active, expires_at). Mail folders on disk: `/var/vmail/<domain>/<local_part>/Maildir`.

## 7. Project structure

```
app/
  Http/Controllers/Admin/        admin panel (guard: admin)
  Http/Controllers/Admin/Auth/   admin login / logout
  Http/Controllers/User/         user panel (guard: web)
  Http/Controllers/User/Auth/    user login / logout
  Http/Middleware/EnsureAccountIsActive.php   blocks deactivated admins and users
  Models/                        Admin, User, UserSetting, Domain, EmailAccount, EmailLog
  Services/Dns/                  DNS checker (MX, SPF, DKIM, DMARC, SSL, PTR)
  Services/Dkim/                 DKIM key generator
  Services/UserUsage.php         a user's sent / received counts and storage (user panel)
  Services/Mail/                 Postfix log import, sending limit + policy service, Dovecot API client,
                                 mailbox size sync, DKIM key export, mail server status checks
  Support/MailboxPassword.php    mailbox passwords in Dovecot SHA512-CRYPT format
  Console/Commands/              domains:check-dns (daily), mail:import-log, mail:sync-dkim (every minute),
                                 mail:sync-usage (every 5 minutes), mail:policy (started by Postfix)
routes/
  web.php                        user panel
  admin.php                      admin panel, mounted at /admin
resources/views/
  layouts/base, admin, user, auth
  admin/…, user/…, auth/…
public/vendor/                   Bootstrap 5.3.9 and Bootstrap Icons 1.13.2 (no build step)
docs/                            this file and INSTALLATION.md
deploy/aapanel-deploy.sh         one-command deploy/update for aaPanel
deploy/mailserver-install.sh     installs Postfix, Dovecot, Rspamd, SSL on the same server (Phase 4)
```

## 8. Phase status

| Phase | Status |
|---|---|
| 1. Project setup: Laravel, MySQL, structure, separate admin/user auth, Bootstrap 5 UI, light/dark theme | **Done** |
| 2. Admin panel: dashboard stats and charts, full user management, domains with DNS checks and DKIM, email accounts | **Done** |
| 3. User panel: dashboard, own mailboxes with mail-app settings and password change, storage and limits, profile, theme and timezone | **Done** |
| 4. Mail server: Postfix, Dovecot, Rspamd, DNS (SPF/DKIM/DMARC/PTR) | **Done** (install with `deploy/mailserver-install.sh`, see INSTALLATION.md part B) |
| 5. Webmail: folders, compose, reply, forward, attachments, search | Pending |
| 6. Email marketing: contacts, CSV import, campaigns, templates, reports | Pending |
| 7. Plans and limits | Pending |
| 8. Security: 2FA, audit logs, permissions, rate limits | Pending (login rate limit already done) |
| 9. Testing | Each phase has its own tests |
| 10. Final deployment | Deploy scripts exist for the app and the mail server |
