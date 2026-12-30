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

Users can have a role, such as "Teacher" (Admin → Roles, table `roles`). `users.role` holds the
role's key, `users.requester_id` the teacher a user belongs to. Each entry of `Role::PERMISSIONS`
is a gate that the pages under `/my-users` ask for; a user who belongs to somebody else is always 404.

With `team.messages` ("Read their emails") a teacher reads the mailboxes of their own users under
`/my-users/{user}/emails` (`MyUserMailController`). It is only for reading: emails stay unread for
their owner. Drafts, Trash and the emails this panel wrote itself (new passwords, login links) stay
closed, also for the search. The activity log says who read which mailbox, once an hour per mailbox.

## 4. Mail flows

### Incoming (Ali on Gmail writes to usman@hunerio.com)
1. Gmail looks up the MX record of `hunerio.com` → our server.
2. Postfix accepts the mail only if `usman@hunerio.com` exists and is active in `email_accounts` (MySQL map).
3. Rspamd checks SPF/DKIM/DMARC and spam score; spam goes to the Spam folder.
4. Postfix hands the mail to Dovecot (LMTP), which stores it in Usman's Maildir and checks quota.
5. The webmail reads the mail live over IMAP. Every open panel page asks `/mail/unread`
   once a minute and shows a "New email" notice when the Inbox has new mail.

### Outgoing (Usman sends from the webmail)
1. Usman writes the mail in Compose (rich text editor, attachments, pictures in the text).
2. The app checks the mailbox and user are active, SMTP is on, the recipients and
   attachments, and that his daily sending limit has room (it only checks here; Postfix counts).
3. The mail is sent through Postfix submission on 127.0.0.1:587 (STARTTLS, master login);
   Postfix's policy service counts the recipients and Rspamd signs it with DKIM.
4. The user sees Postfix's **real** answer ("250 2.0.0 Ok: queued as …"). When Postfix refuses
   or does not answer, the error is shown and the mail is kept in Drafts. No fake success.
5. A copy (with the Bcc recipients) is saved to the Sent folder over IMAP.
6. `mail:import-log` writes each recipient's delivery result to `email_logs`; the Sent message
   shows it (delivered / trying again / bounced / failed, with the remote server's answer).

### Where messages live (Phase 5: webmail)
Dovecot's Maildir is the only copy. The webmail reads folders, lists, messages and
attachments live over IMAP (`app/Services/Webmail`, library directorytree/imapengine) and
stores no mail in MySQL, so nothing can get out of step with what mail apps show. Search
runs on the server (IMAP SEARCH); list previews are read as short partial fetches.

| Part | How |
|---|---|
| Login | IMAP 127.0.0.1:993 and SMTP 127.0.0.1:587 as `usman@hunerio.com*webmail` (Dovecot master user); mailbox passwords are never stored readable |
| Folders | Inbox, Drafts, Sent, Archive, Spam, Trash found by their special-use flag (created when missing); own folders can be added, renamed and deleted |
| Starred | Flagged mail of all folders except Spam and Trash |
| Reading | HTML is cleaned (symfony/html-sanitizer) and shown in a sandboxed frame without scripts; a Content Security Policy blocks pictures from the internet until the user allows them |
| Replies | Reply, reply all and forward set In-Reply-To/References; the conversation lists the related mail from Inbox, Sent and Archive |
| Drafts | Saved in the Drafts folder (IMAP); a saved draft replaces the older version |
| Attachments | Up to 10 files and 18 MB together (Postfix takes 25 MB); programs and scripts are refused; downloads are sent as files, never shown as pages |
| New mail | `/mail/unread` (cached 30 s) gives each mailbox's unread count and newest unread mail |

### How the app and the mail server work together (Phase 4)

| Need | How |
|---|---|
| Who exists, passwords, IMAP/SMTP switches, suspended or expired users | Postfix and Dovecot query MySQL on every login and delivery: changes in the panel apply at once |
| Daily sending limit | Postfix asks `php artisan mail:policy` (Postfix policy protocol) at the end of each authenticated mail; it counts recipients in `mail_send_counters` and refuses over the limit |
| Real delivery results | Postfix log → `mail:import-log` (every minute) → `email_logs` (sent / bounced / queued / failed / received, with the remote server's answer) |
| Email queue, sending speed, port 25 | `deploy/mail-queue-agent.py` (root, every ten seconds) writes `status.json` for Admin → Email Queue and sets the speed the admin saved in `wanted.json`; it pauses the line while port 25 is closed. The buttons "Check now" and "Restart mail server" write `ask.json`: only these two actions, each with a shortest break, are done by root |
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
| 5 | `email_messages` | imap_uid, message_id, in_reply_to, thread_key, from_name, from_email, to/cc (json), subject, snippet, sent_at, is_read, is_starred, has_attachments, size_bytes; FULLTEXT(subject, snippet, from_name, from_email) | email_account (cascade), folder (cascade) | Not built: the webmail reads IMAP live (see 4) |
| 6 | `email_folders` | name, imap_path, type (inbox/sent/drafts/spam/trash/starred/archive/custom), uidvalidity, last_uid, unread_count, total_count | email_account (cascade) | Not built: the webmail reads IMAP live (see 4) |
| 7 | `email_attachments` | filename, mime_type, size_bytes, imap_part (incoming) or storage_path (drafts/outgoing) | email_message (cascade) | Not built: the webmail reads IMAP live (see 4) |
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
| 5. Webmail: folders, compose, reply, forward, drafts, attachments, search, starred, own folders, new-mail notice, delivery status | **Done** |
| 6. Email marketing: contacts, CSV import, campaigns, templates, reports | Pending |
| 7. Plans and limits | Pending |
| 8. Security: 2FA, audit logs, permissions, rate limits | Pending (login rate limit already done) |
| 9. Testing | Each phase has its own tests |
| 10. Final deployment | Deploy scripts exist for the app and the mail server |
