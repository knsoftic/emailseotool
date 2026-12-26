# Run with: bash /www/wwwroot/hunario.com/deploy/mailserver-install.sh   (as root)
#
# Installs the mail server for the Hunario app:
#   Postfix  - receives mail (port 25) and sends mail from mail apps (587 / 465, login required)
#   Dovecot  - IMAP (993), mailboxes in /var/vmail, quotas, Spam folder
#   Rspamd   - spam filter and DKIM signing of outgoing mail
#   Certbot  - Let's Encrypt certificate for the mail host (e.g. mail.hunario.com)
# Postfix and Dovecot read the app's `domains` and `email_accounts` tables directly,
# so mailboxes created in the admin panel work at once.
#
# Before running:
#   1. The app is deployed and up to date: bash /root/deploy-hunario.sh
#   2. The A record of the mail host (mail.hunario.com) points to this server.
# Safe to run again: it rewrites only its own config files and keeps all mail.
# Supported: Ubuntu 22.04 / 24.04 / 26.04, Debian 12.
set -euo pipefail

# ===================== Settings =====================
DOMAIN="hunario.com"
SITE="/www/wwwroot/hunario.com"
VMAIL_DIR="/var/vmail"
DKIM_DIR="/var/lib/hunario-dkim"
MAIL_LOG="/var/log/hunario-mail.log"
ACME_ROOT="/var/www/hunario-acme"
DOVEADM_PORT=8095
POLICY="hunariopolicy"
# ====================================================

say()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33mWARNING: %s\033[0m\n' "$*" >&2; }
die()  { printf '\n\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

[ -r /dev/tty ] || die "No terminal found. Run this in aaPanel Terminal or SSH."
exec 3</dev/tty
[ "$(id -u)" -eq 0 ] || die "Run this as root."

# ---------- System ----------
. /etc/os-release
case "$ID:$VERSION_ID" in
  ubuntu:22.04|ubuntu:24.04|ubuntu:26.04|debian:12) ;;
  *) die "This script supports Ubuntu 22.04 / 24.04 and Debian 12. This server runs: $PRETTY_NAME" ;;
esac
CODENAME="$VERSION_CODENAME"

[ -f "$SITE/artisan" ] || die "$SITE has no Laravel app. Run the deploy script first."
id www >/dev/null 2>&1 || die "The aaPanel web user 'www' does not exist."
if [ -d /www/server/panel/plugin/mail_sys ]; then
  [ -f /www/vmail/postfixadmin.db ] && die "aaPanel's own Mail Server plugin is set up and has mail data (/www/vmail). Move that mail first and uninstall the plugin (aaPanel > App Store)."
  die "aaPanel's Mail Server plugin is installed (never set up, no mail data). Uninstall it first: aaPanel > App Store > Installed > Mail Server > Uninstall, then run this script again. Uninstalling it later could remove Postfix and Dovecot."
fi
cd "$SITE"

NGINX_CONF="/www/server/panel/vhost/nginx/$DOMAIN.conf"
[ -f "$NGINX_CONF" ] || die "$NGINX_CONF not found. This script is for aaPanel with Nginx."
PHPV=$(grep -m1 -oE 'enable-php-[0-9]+' "$NGINX_CONF" || true)
PHPV=${PHPV##*-}
PHP="/www/server/php/$PHPV/bin/php"
[ -x "$PHP" ] || die "PHP of the site not found ($PHP)."
php_cli() { "$PHP" -d disable_functions= -d memory_limit=-1 "$@"; }
as_www() { runuser -u www -- "$PHP" -d disable_functions= "$@"; }

COMMANDS=$(as_www artisan list --raw --no-ansi 2>/dev/null || true)
grep -q '^mail:policy' <<<"$COMMANDS" \
  || die "The app code is too old for the mail server. Update it first: bash /root/deploy-hunario.sh"

ask() {
  local v=""
  printf '%s%s: ' "$2" "${3:+ [$3]}" >&2
  read -r -u 3 v || true
  printf -v "$1" '%s' "${v:-${3:-}}"
}
ask_secret() {
  local v=""
  printf '%s: ' "$2" >&2
  read -r -s -u 3 v || true
  echo >&2
  printf -v "$1" '%s' "$v"
}
env_get() {
  local v
  v=$(grep -m1 "^$1=" .env | cut -d= -f2- || true)
  v=${v#\"}; v=${v%\"}; v=${v#\'}; v=${v%\'}
  printf '%s' "$v"
}
env_set() {
  K="$1" V="$2" php_cli -r '
$f = ".env"; $k = getenv("K"); $line = $k . "=" . getenv("V");
$s = file_get_contents($f);
$re = "/^" . preg_quote($k, "/") . "=.*$/m";
if (preg_match($re, $s)) { $s = preg_replace_callback($re, fn () => $line, $s, 1); }
else { $s = rtrim($s, "\n") . "\n" . $line . "\n"; }
file_put_contents($f, $s);'
}
random_hex() { php_cli -r "echo bin2hex(random_bytes($1));"; }
listening() { ss -ltn "sport = :$1" 2>/dev/null | grep -c LISTEN || true; }

# ---------- Settings from the app ----------
[ "$(env_get DB_CONNECTION)" = "mysql" ] || die "The app does not use MySQL (.env DB_CONNECTION)."
DB_NAME=$(env_get DB_DATABASE)
[ -n "$DB_NAME" ] || die "DB_DATABASE is empty in $SITE/.env."
MAIL_HOST=$(env_get MAIL_SERVER_HOSTNAME)
[ -n "$MAIL_HOST" ] || MAIL_HOST="mail.$DOMAIN"
SERVER_IP=$(env_get MAIL_SERVER_IP)

say "Checking the server before installing anything"

RESOLVED=$(getent ahostsv4 "$MAIL_HOST" 2>/dev/null | awk 'NR==1 {print $1}' || true)
[ -n "$RESOLVED" ] || die "$MAIL_HOST has no A record yet. Add it at your DNS provider (pointing to this server) and wait a few minutes."
if [ -z "$SERVER_IP" ]; then
  SERVER_IP="$RESOLVED"
  warn "MAIL_SERVER_IP was empty; using $SERVER_IP (from DNS)."
fi
[ "$RESOLVED" = "$SERVER_IP" ] || die "$MAIL_HOST points to $RESOLVED, but this server is $SERVER_IP. Fix the A record first."
echo "DNS: $MAIL_HOST -> $SERVER_IP (this server)."

# Postfix/Dovecot from an earlier run are fine; sendmail and exim4 are replaced when Postfix is installed.
BUSY=$(ss -ltnpH 2>/dev/null | awk '$4 ~ /:(25|465|587|993)$/' | grep -vE '"(master|dovecot|exim4|sendmail[a-z-]*)"' || true)
[ -z "$BUSY" ] || die "Another program already uses a mail port:
$BUSY"
DOVEADM_BUSY=$(ss -ltnpH "sport = :$DOVEADM_PORT" 2>/dev/null | grep -v '"dovecot"' || true)
[ -z "$DOVEADM_BUSY" ] || die "Port $DOVEADM_PORT (Dovecot API) is used by another program. Change DOVEADM_PORT at the top of this script."

if timeout 12 bash -c 'exec 3<>/dev/tcp/gmail-smtp-in.l.google.com/25 && read -t 8 -r l <&3' 2>/dev/null; then
  echo "Outbound port 25: open."
else
  warn "Outbound port 25 is BLOCKED by your VPS provider: receiving will work, but sending to Gmail etc. will not until they open it."
fi

# ---------- MySQL login for Postfix and Dovecot ----------
# They use the app's own database user from .env, so no MySQL root password is needed.
# The config files that hold it can only be read by root and the mail services.
MAILDB_USER=$(env_get DB_USERNAME)
MAILDB_PASS=$(env_get DB_PASSWORD)
MAILDB_PORT=$(env_get DB_PORT)
[ -n "$MAILDB_PORT" ] || MAILDB_PORT=3306
[ -n "$MAILDB_USER" ] && [ -n "$MAILDB_PASS" ] || die "DB_USERNAME or DB_PASSWORD is empty in $SITE/.env."
case "$MAILDB_USER$MAILDB_PASS$DB_NAME$MAILDB_PORT" in
  *[^A-Za-z0-9._@+=-]*) die "The database name, user or password in .env has characters the mail config cannot hold safely (allowed: letters, digits and . _ @ + = -). Set a password of letters and digits in aaPanel > Databases, run bash /root/deploy-hunario.sh (it asks for it), then run this script again." ;;
esac

CHECK=$(U="$MAILDB_USER" P="$MAILDB_PASS" DB="$DB_NAME" PORT="$MAILDB_PORT" php_cli -r '
try {
  $db = new PDO("mysql:host=127.0.0.1;port=" . getenv("PORT") . ";dbname=" . getenv("DB"), getenv("U"), getenv("P"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $count = $db->query("SELECT COUNT(*) FROM email_accounts a JOIN domains d ON d.id = a.domain_id JOIN users u ON u.id = a.user_id WHERE a.is_active = 1 AND u.is_active = 1 AND (u.expires_at IS NULL OR u.expires_at > UTC_TIMESTAMP())")->fetchColumn();
  $auth = "unknown";
  try {
    $create = (string) $db->query("SHOW CREATE USER CURRENT_USER()")->fetchColumn();
    $auth = preg_match("/IDENTIFIED WITH .?([a-z_]+)/", $create, $m) ? $m[1] : "mysql_native_password";
  } catch (Throwable $e) {
  }
  echo "OK ", $count, " ", $auth, " ", $db->query("SELECT VERSION()")->fetchColumn();
} catch (Throwable $e) {
  echo "ERROR ", $e->getMessage();
}')
case "$CHECK" in
  OK*) read -r _ MAILBOXES MYSQL_AUTH MYSQL_VERSION <<<"$CHECK"
       echo "MySQL $MYSQL_VERSION: Postfix and Dovecot will log in as $MAILDB_USER ($MYSQL_AUTH), $MAILBOXES active mailboxes." ;;
  *) die "Postfix and Dovecot must reach MySQL at 127.0.0.1:$MAILDB_PORT as $MAILDB_USER, but that fails: ${CHECK#ERROR }" ;;
esac

ask LE_EMAIL "Email for SSL certificate expiry warnings (Enter = none)" ""

# ---------- Packages ----------
say "Installing Postfix, Dovecot, Certbot"
export DEBIAN_FRONTEND=noninteractive
echo "postfix postfix/main_mailer_type select Internet Site" | debconf-set-selections
echo "postfix postfix/mailname string $MAIL_HOST" | debconf-set-selections
apt-get update -qq
# Only one mail server can run: installing Postfix removes sendmail / exim4.
OTHER_MTA=$(dpkg-query -W -f='${Package} ${db:Status-Status}\n' sendmail-bin 'exim4-daemon-*' 2>/dev/null | awk '$2 == "installed" {print $1}' | tr '\n' ' ' || true)
OTHER_MTA=${OTHER_MTA% }
if [ -n "$OTHER_MTA" ]; then
  echo "Replacing $OTHER_MTA with Postfix."
  systemctl stop sendmail exim4 >/dev/null 2>&1 || true
fi
apt-get install -y -qq postfix postfix-mysql dovecot-core dovecot-imapd dovecot-lmtpd dovecot-mysql \
  dovecot-sieve certbot rsyslog logrotate cron curl ca-certificates >/dev/null
if ss -ltnpH 2>/dev/null | grep -qE '"(sendmail[a-z-]*|exim4)"'; then
  die "sendmail or exim4 still runs on the mail ports. Remove it (apt-get remove sendmail-bin) and run this script again."
fi

DV=$(dovecot --version | awk '{print $1}')
case "$DV" in
  2.3.*) DOVECOT_24=0 ;;
  2.4.*) DOVECOT_24=1 ;;
  *) die "Dovecot $DV is installed; this script supports Dovecot 2.3 and 2.4." ;;
esac

say "Installing Rspamd (spam filter, DKIM signing)"
apt-get install -y -qq --no-install-recommends rspamd >/dev/null
RSPAMD_USER=_rspamd
id "$RSPAMD_USER" >/dev/null 2>&1 || RSPAMD_USER=rspamd
id "$RSPAMD_USER" >/dev/null 2>&1 || die "Rspamd user not found after install."

# ---------- Mail storage ----------
say "Mail storage in $VMAIL_DIR"
getent group vmail >/dev/null || groupadd --system vmail
id vmail >/dev/null 2>&1 || useradd --system -g vmail -d "$VMAIL_DIR" -s /usr/sbin/nologin vmail
install -d -o vmail -g vmail -m 0770 "$VMAIL_DIR"
VMAIL_UID=$(id -u vmail)
VMAIL_GID=$(id -g vmail)

# ---------- SSL certificate for the mail host ----------
say "SSL certificate for $MAIL_HOST (Let's Encrypt)"
install -d -m 0755 "$ACME_ROOT"
ACME_VHOST="/www/server/panel/vhost/nginx/0.hunario-mail-acme.conf"
cat > "$ACME_VHOST" <<NGX
# Written by mailserver-install.sh: lets Let's Encrypt verify $MAIL_HOST (also for renewals).
server {
    listen 80;
    server_name $MAIL_HOST;
    location ^~ /.well-known/acme-challenge/ {
        root $ACME_ROOT;
        default_type "text/plain";
    }
    location / {
        return 404;
    }
}
NGX
NGINX_BIN=/www/server/nginx/sbin/nginx
if ! "$NGINX_BIN" -t >/dev/null 2>&1; then
  rm -f "$ACME_VHOST"
  "$NGINX_BIN" -t || true
  die "Nginx config test failed after adding $ACME_VHOST (removed again)."
fi
if [ -x /etc/init.d/nginx ]; then /etc/init.d/nginx reload >/dev/null; else "$NGINX_BIN" -s reload; fi

if [ -n "$LE_EMAIL" ]; then LE_ARGS=(--email "$LE_EMAIL"); else LE_ARGS=(--register-unsafely-without-email); fi
echo "By continuing you accept the Let's Encrypt terms: https://letsencrypt.org/repository/"
certbot certonly --webroot -w "$ACME_ROOT" -d "$MAIL_HOST" --non-interactive --agree-tos \
  --keep-until-expiring "${LE_ARGS[@]}" \
  || die "Could not get the certificate. Check that http://$MAIL_HOST/ reaches this server (A record, port 80 open)."
CERT="/etc/letsencrypt/live/$MAIL_HOST/fullchain.pem"
KEY="/etc/letsencrypt/live/$MAIL_HOST/privkey.pem"
[ -f "$CERT" ] || die "Certificate file $CERT not found."
install -d /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/hunario-mail.sh <<'HOOK'
#!/bin/sh
# Reload the mail services after Let's Encrypt renews the certificate.
systemctl reload postfix dovecot >/dev/null 2>&1 || true
HOOK
chmod 755 /etc/letsencrypt/renewal-hooks/deploy/hunario-mail.sh

# ---------- Postfix ----------
say "Configuring Postfix"
[ -f /etc/postfix/main.cf.before-hunario ] || cp /etc/postfix/main.cf /etc/postfix/main.cf.before-hunario
[ -f /etc/postfix/master.cf.before-hunario ] || cp /etc/postfix/master.cf /etc/postfix/master.cf.before-hunario
echo "$MAIL_HOST" > /etc/mailname
# Keep the compatibility level the package set (3.9 on Ubuntu 26.04).
COMPAT=$(postconf -h compatibility_level 2>/dev/null || true)
case "$COMPAT" in 3.*) ;; *) COMPAT=3.6 ;; esac

cat > /etc/postfix/main.cf <<CF
# Written by mailserver-install.sh (Hunario). Run the script again instead of editing.
compatibility_level = $COMPAT
myhostname = $MAIL_HOST
myorigin = \$myhostname
mydestination = \$myhostname, localhost
mynetworks = 127.0.0.0/8
inet_interfaces = all
inet_protocols = ipv4
smtpd_banner = \$myhostname ESMTP
biff = no
append_dot_mydomain = no
readme_directory = no
alias_maps = hash:/etc/aliases
alias_database = hash:/etc/aliases
recipient_delimiter = +
enable_long_queue_ids = yes
message_size_limit = 26214400
mailbox_size_limit = 0
disable_vrfy_command = yes
smtpd_helo_required = yes

# TLS
smtpd_tls_cert_file = $CERT
smtpd_tls_key_file = $KEY
smtpd_tls_security_level = may
smtpd_tls_auth_only = yes
smtpd_tls_protocols = >=TLSv1.2
smtpd_tls_mandatory_protocols = >=TLSv1.2
smtpd_tls_loglevel = 1
smtpd_tls_session_cache_database = btree:\${data_directory}/smtpd_scache
smtp_tls_security_level = may
smtp_tls_CApath = /etc/ssl/certs
smtp_tls_loglevel = 1
smtp_tls_session_cache_database = btree:\${data_directory}/smtp_scache

# Outgoing mail: one connection per email and a pause between two emails. The
# provider allows few connections a minute and closes port 25 above that. The
# speed is changed in Admin > Email Queue (deploy/mail-queue-agent.py sets it).
smtp_mx_address_limit = 1
smtp_mx_session_limit = 1
smtp_transport_rate_delay = 30s

# Domains and mailboxes come from the app database (active ones only)
virtual_mailbox_domains = proxy:mysql:/etc/postfix/mysql/domains.cf
virtual_mailbox_maps = proxy:mysql:/etc/postfix/mysql/mailboxes.cf
virtual_transport = lmtp:unix:private/dovecot-lmtp

# Logins on ports 587 / 465 are checked by Dovecot; a mailbox may only send as itself
smtpd_sasl_type = dovecot
smtpd_sasl_path = private/auth
smtpd_sasl_auth_enable = no
smtpd_sender_login_maps = proxy:mysql:/etc/postfix/mysql/sender-login.cf

smtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination
smtpd_recipient_restrictions = reject_non_fqdn_recipient, reject_unknown_recipient_domain,
    permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination
smtpd_helo_restrictions = permit_mynetworks, permit_sasl_authenticated,
    reject_invalid_helo_hostname, reject_non_fqdn_helo_hostname
smtpd_sender_restrictions = permit_mynetworks, reject_non_fqdn_sender, reject_unknown_sender_domain
smtpd_data_restrictions = reject_unauth_pipelining

# Daily sending limit: the app's policy service (master.cf "$POLICY").
# It runs with pcre.jit=0: programs Postfix starts may not allocate executable
# memory, and PHP's PCRE JIT then fails ("Server configuration problem").
hunario_eod_restrictions = check_policy_service unix:private/$POLICY
${POLICY}_time_limit = 3600s

# Rspamd: spam filter and DKIM signing
smtpd_milters = inet:127.0.0.1:11332
non_smtpd_milters = \$smtpd_milters
milter_default_action = accept
milter_protocol = 6
milter_mail_macros = i {mail_addr} {client_addr} {client_name} {auth_authen}

# Log each Subject line: the app shows it in its email statistics
header_checks = regexp:/etc/postfix/hunario_header_checks
CF

printf '/^Subject:/ INFO\n' > /etc/postfix/hunario_header_checks

install -d -m 0750 -o root -g postfix /etc/postfix/mysql
map() {
  cat > "/etc/postfix/mysql/$1.cf" <<MAP
# Written by mailserver-install.sh
hosts = inet:127.0.0.1:$MAILDB_PORT
user = $MAILDB_USER
password = $MAILDB_PASS
dbname = $DB_NAME
query = $2
MAP
  chown root:postfix "/etc/postfix/mysql/$1.cf"
  chmod 0640 "/etc/postfix/mysql/$1.cf"
}
ACTIVE_USER="u.is_active = 1 AND (u.expires_at IS NULL OR u.expires_at > UTC_TIMESTAMP())"
map domains "SELECT name FROM domains WHERE name = '%s' AND is_active = 1"
map mailboxes "SELECT a.email FROM email_accounts a JOIN domains d ON d.id = a.domain_id JOIN users u ON u.id = a.user_id WHERE a.email = '%s' AND a.is_active = 1 AND d.is_active = 1 AND $ACTIVE_USER"
map sender-login "SELECT email FROM email_accounts WHERE email = '%s'"

# master.cf: Postfix's own clean copy plus our block (no leftovers from other mail setups).
if [ -f /usr/share/postfix/master.cf.dist ]; then
  cp /usr/share/postfix/master.cf.dist /etc/postfix/master.cf
else
  sed -i '/^# BEGIN hunario-mail/,/^# END hunario-mail/d' /etc/postfix/master.cf
fi
SUBMIT_OPTS="  -o smtpd_sasl_auth_enable=yes
  -o smtpd_tls_auth_only=yes
  -o smtpd_helo_restrictions=
  -o smtpd_client_restrictions=permit_sasl_authenticated,reject
  -o smtpd_sender_restrictions=reject_sender_login_mismatch,permit_sasl_authenticated,reject
  -o smtpd_relay_restrictions=permit_sasl_authenticated,reject
  -o smtpd_recipient_restrictions=permit_sasl_authenticated,reject
  -o smtpd_end_of_data_restrictions=\$hunario_eod_restrictions
  -o milter_macro_daemon_name=ORIGINATING"
cat >> /etc/postfix/master.cf <<MCF
# BEGIN hunario-mail (written by mailserver-install.sh)
submission inet n       -       -       -       -       smtpd
  -o syslog_name=postfix/submission
  -o smtpd_tls_security_level=encrypt
$SUBMIT_OPTS
465       inet  n       -       -       -       -       smtpd
  -o syslog_name=postfix/submissions
  -o smtpd_tls_wrappermode=yes
$SUBMIT_OPTS
$POLICY unix  -       n       n       -       0       spawn
  user=www argv=$PHP -d disable_functions= -d pcre.jit=0 $SITE/artisan mail:policy
# END hunario-mail
MCF

newaliases
postfix check || die "Postfix reports a configuration problem (see above)."
# Real test of Postfix's own MySQL login (it may differ from PHP's).
LOOKUP=$(postmap -q "$DOMAIN" "mysql:/etc/postfix/mysql/domains.cf" 2>&1 || true)
case "$LOOKUP" in
  *warning:*|*fatal:*|*error*) die "Postfix cannot read the app database as $MAILDB_USER: $LOOKUP" ;;
esac
DUPLICATE=$(postconf -M 2>/dev/null | awk '{print $1 "/" $2}' | sort | uniq -d)
[ -z "$DUPLICATE" ] || die "/etc/postfix/master.cf defines these services twice: $DUPLICATE. Remove the older lines (outside the hunario-mail block) and run again."

# ---------- Dovecot ----------
say "Configuring Dovecot $DV"
[ -f /etc/dovecot/dovecot.conf.before-hunario ] || cp /etc/dovecot/dovecot.conf /etc/dovecot/dovecot.conf.before-hunario

DOVEADM_KEY=$(env_get DOVEADM_API_KEY)
[ -n "$DOVEADM_KEY" ] || DOVEADM_KEY=$(random_hex 24)
MASTER_USER="webmail"
MASTER_PASS=$(env_get MAIL_IMAP_MASTER_PASSWORD)
[ -n "$MASTER_PASS" ] || MASTER_PASS=$(random_hex 20)

# Master login for the webmail (Phase 5): "user@domain*webmail". SHA512-CRYPT, like the mailboxes.
MASTER_HASH=$(P="$MASTER_PASS" php_cli -r 'echo "{SHA512-CRYPT}" . crypt(getenv("P"), "\$6\$" . bin2hex(random_bytes(8)));')
printf '%s:%s\n' "$MASTER_USER" "$MASTER_HASH" > /etc/dovecot/hunario-master-users
chown root:dovecot /etc/dovecot/hunario-master-users
chmod 0640 /etc/dovecot/hunario-master-users

install -d -m 0755 /etc/dovecot/sieve
cat > /etc/dovecot/sieve/spam-to-folder.sieve <<'SIEVE'
# Mail that Rspamd marks as spam goes to the Spam folder.
require ["fileinto", "mailbox"];
if header :contains "X-Spam" "Yes" {
  fileinto :create "Spam";
  stop;
}
SIEVE

# Who may log in: active mailbox, domain and user, not expired. IMAP needs "IMAP access"
# (the webmail on 127.0.0.1 always may); sending from mail apps (Postfix login) needs "SMTP access".
ACTIVE_LOGIN="a.is_active = 1 AND d.is_active = 1 AND $ACTIVE_USER"
ACCOUNT_JOIN="FROM email_accounts a JOIN domains d ON d.id = a.domain_id JOIN users u ON u.id = a.user_id"

if [ "$DOVECOT_24" = 1 ]; then
  rm -f /etc/dovecot/hunario-sql.conf.ext
  cat > /etc/dovecot/dovecot.conf <<DOV
dovecot_config_version = 2.4.0
dovecot_storage_version = 2.4.0
# Written by mailserver-install.sh (Hunario, Dovecot 2.4). Run the script again instead of editing.

protocols {
  imap = yes
  lmtp = yes
  pop3 = no
  submission = no
}
listen = *
log_path = syslog
syslog_facility = mail

mail_driver = maildir
mail_path = %{home}/Maildir
mail_uid = vmail
mail_gid = vmail
mail_privileged_group = vmail
first_valid_uid = $VMAIL_UID
last_valid_uid = $VMAIL_UID
first_valid_gid = $VMAIL_GID
last_valid_gid = $VMAIL_GID

ssl = required
ssl_server {
  cert_file = $CERT
  key_file = $KEY
}
ssl_min_protocol = TLSv1.2

auth_mechanisms = plain login
auth_master_user_separator = *

sql_driver = mysql
mysql 127.0.0.1 {
  port = $MAILDB_PORT
  user = $MAILDB_USER
  password = $MAILDB_PASS
  dbname = $DB_NAME
}

passdb master {
  driver = passwd-file
  passwd_file_path = /etc/dovecot/hunario-master-users
  master = yes
  result_success = continue
}
passdb sql {
  query = SELECT a.email AS user, a.password_hash AS password $ACCOUNT_JOIN WHERE a.email = '%{user}' AND $ACTIVE_LOGIN AND ('%{protocol}' <> 'imap' OR a.imap_enabled = 1 OR '%{remote_ip}' = '127.0.0.1') AND ('%{protocol}' <> 'smtp' OR a.smtp_enabled = 1)
}
userdb sql {
  query = SELECT CONCAT('$VMAIL_DIR/', d.name, '/', a.local_part) AS home, CONCAT(a.quota_mb, 'M') AS quota_storage_size FROM email_accounts a JOIN domains d ON d.id = a.domain_id WHERE a.email = '%{user}'
  iterate_query = SELECT email AS user FROM email_accounts
}

mail_plugins {
  quota = yes
}
quota "User quota" {
  driver = count
}
sieve_script spam {
  type = before
  driver = file
  path = /etc/dovecot/sieve/spam-to-folder.sieve
}

namespace inbox {
  inbox = yes
  separator = /
  mailbox Drafts {
    auto = subscribe
    special_use = \Drafts
  }
  mailbox Sent {
    auto = subscribe
    special_use = \Sent
  }
  mailbox Spam {
    auto = subscribe
    special_use = \Junk
  }
  mailbox Trash {
    auto = subscribe
    special_use = \Trash
  }
  mailbox Archive {
    auto = subscribe
    special_use = \Archive
  }
}

service imap-login {
  inet_listener imap {
    port = 0
  }
  inet_listener imaps {
    port = 993
    ssl = yes
  }
}
service lmtp {
  unix_listener /var/spool/postfix/private/dovecot-lmtp {
    mode = 0600
    user = postfix
    group = postfix
  }
}
service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
  unix_listener auth-userdb {
    mode = 0600
    user = vmail
  }
}
service auth-worker {
  user = dovecot
}
doveadm_api_key = $DOVEADM_KEY
service doveadm {
  inet_listener http {
    port = $DOVEADM_PORT
    listen = 127.0.0.1
    type = http
  }
}

protocol imap {
  mail_plugins {
    imap_quota = yes
  }
}
protocol lmtp {
  mail_plugins {
    sieve = yes
  }
}
DOV
else
  SSL_DH=""
  [ -f /usr/share/dovecot/dh.pem ] && SSL_DH="ssl_dh = </usr/share/dovecot/dh.pem"
  cat > /etc/dovecot/dovecot.conf <<DOV
# Written by mailserver-install.sh (Hunario, Dovecot 2.3). Run the script again instead of editing.
protocols = imap lmtp
listen = *
mail_location = maildir:~/Maildir
mail_privileged_group = vmail
first_valid_uid = $VMAIL_UID
last_valid_uid = $VMAIL_UID
first_valid_gid = $VMAIL_GID
last_valid_gid = $VMAIL_GID
mail_plugins = \$mail_plugins quota
log_path = syslog
syslog_facility = mail
auth_verbose = yes
auth_mechanisms = plain login
disable_plaintext_auth = yes
auth_master_user_separator = *
ssl = required
ssl_cert = <$CERT
ssl_key = <$KEY
ssl_min_protocol = TLSv1.2
ssl_prefer_server_ciphers = yes
$SSL_DH
doveadm_api_key = $DOVEADM_KEY

namespace inbox {
  inbox = yes
  separator = /
  mailbox Drafts {
    auto = subscribe
    special_use = \Drafts
  }
  mailbox Sent {
    auto = subscribe
    special_use = \Sent
  }
  mailbox Spam {
    auto = subscribe
    special_use = \Junk
  }
  mailbox Trash {
    auto = subscribe
    special_use = \Trash
  }
  mailbox Archive {
    auto = subscribe
    special_use = \Archive
  }
}

passdb {
  driver = passwd-file
  args = scheme=SHA512-CRYPT /etc/dovecot/hunario-master-users
  master = yes
  result_success = continue
}
passdb {
  driver = sql
  args = /etc/dovecot/hunario-sql.conf.ext
}
userdb {
  driver = sql
  args = /etc/dovecot/hunario-sql.conf.ext
}

service imap-login {
  inet_listener imap {
    port = 0
  }
  inet_listener imaps {
    port = 993
    ssl = yes
  }
}
service lmtp {
  unix_listener /var/spool/postfix/private/dovecot-lmtp {
    mode = 0600
    user = postfix
    group = postfix
  }
}
service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
  unix_listener auth-userdb {
    mode = 0600
    user = vmail
  }
}
service auth-worker {
  user = dovecot
}
service doveadm {
  inet_listener http {
    port = $DOVEADM_PORT
    address = 127.0.0.1
  }
}

protocol lmtp {
  mail_plugins = \$mail_plugins sieve
  postmaster_address = postmaster@$DOMAIN
}
protocol imap {
  mail_plugins = \$mail_plugins imap_quota
  mail_max_userip_connections = 30
}
plugin {
  quota = maildir:User quota
  quota_exceeded_message = Mailbox is full.
  sieve_before = /etc/dovecot/sieve/spam-to-folder.sieve
}
DOV
  cat > /etc/dovecot/hunario-sql.conf.ext <<SQL
# Written by mailserver-install.sh
driver = mysql
connect = host=127.0.0.1 port=$MAILDB_PORT dbname=$DB_NAME user=$MAILDB_USER password=$MAILDB_PASS
default_pass_scheme = SHA512-CRYPT
password_query = SELECT a.email AS user, a.password_hash AS password $ACCOUNT_JOIN WHERE a.email = '%u' AND $ACTIVE_LOGIN AND ('%s' <> 'imap' OR a.imap_enabled = 1 OR '%r' = '127.0.0.1') AND ('%s' <> 'smtp' OR a.smtp_enabled = 1)
user_query = SELECT CONCAT('$VMAIL_DIR/', d.name, '/', a.local_part) AS home, $VMAIL_UID AS uid, $VMAIL_GID AS gid, CONCAT('*:storage=', a.quota_mb, 'M') AS quota_rule FROM email_accounts a JOIN domains d ON d.id = a.domain_id WHERE a.email = '%u'
iterate_query = SELECT email AS user FROM email_accounts
SQL
  chown root:dovecot /etc/dovecot/hunario-sql.conf.ext
  chmod 0640 /etc/dovecot/hunario-sql.conf.ext
fi
# dovecot.conf holds the Dovecot API key (and on 2.4 the MySQL password).
chown root:dovecot /etc/dovecot/dovecot.conf
chmod 0640 /etc/dovecot/dovecot.conf

DOVECONF_OK=1
DOVECONF_ERR=$(doveconf -n 2>&1 >/dev/null) || DOVECONF_OK=0
if [ "$DOVECONF_OK" = 0 ] && [ "$DOVECOT_24" = 1 ] && grep -q "listen" <<<"$DOVECONF_ERR"; then
  # This Dovecot build has no per-listener address: the API then listens on all addresses,
  # still protected by its key; its port is not opened in the firewall.
  sed -i '/^    listen = 127.0.0.1$/d' /etc/dovecot/dovecot.conf
  warn "Dovecot API listens on port $DOVEADM_PORT of all addresses (key protected). Keep port $DOVEADM_PORT closed in the firewall."
  DOVECONF_OK=1
  DOVECONF_ERR=$(doveconf -n 2>&1 >/dev/null) || DOVECONF_OK=0
fi
if [ "$DOVECONF_OK" = 0 ]; then
  printf '%s\n' "$DOVECONF_ERR" >&2
  cp /etc/dovecot/dovecot.conf /root/dovecot.conf.failed
  cp /etc/dovecot/dovecot.conf.before-hunario /etc/dovecot/dovecot.conf
  die "Dovecot does not accept the new config (message above). The old config is back; the failed one is in /root/dovecot.conf.failed."
fi
[ -z "$DOVECONF_ERR" ] || printf '%s\n' "$DOVECONF_ERR" >&2

sievec /etc/dovecot/sieve/spam-to-folder.sieve
chmod 0644 /etc/dovecot/sieve/spam-to-folder.sieve /etc/dovecot/sieve/spam-to-folder.svbin

# ---------- Rspamd ----------
say "Configuring Rspamd"
install -d -o www -g "$RSPAMD_USER" -m 2750 "$DKIM_DIR"
cat > /etc/rspamd/local.d/worker-proxy.inc <<'RSP'
# Written by mailserver-install.sh: Postfix talks to Rspamd as a milter.
bind_socket = "127.0.0.1:11332";
milter = yes;
timeout = 120s;
upstream "local" {
  default = yes;
  self_scan = yes;
}
RSP
cat > /etc/rspamd/local.d/actions.conf <<'RSP'
# Written by mailserver-install.sh. Score 6+: delivered to Spam. Score 15+: refused.
reject = 15;
add_header = 6;
greylist = null;
RSP
cat > /etc/rspamd/local.d/dkim_signing.conf <<'RSP'
# Written by mailserver-install.sh. Keys come from the app (php artisan mail:sync-dkim).
enabled = true;
sign_authenticated = true;
sign_local = true;
use_domain = "header";
use_esld = false;
# Only signs when the From domain matches the login's domain: no signing for forged From lines.
allow_username_mismatch = false;
try_fallback = false;
selector = "mail";
path = "__DKIM_DIR__/$domain.$selector.key";
selector_map = "__DKIM_DIR__/selectors.map";
RSP
sed -i "s#__DKIM_DIR__#$DKIM_DIR#g" /etc/rspamd/local.d/dkim_signing.conf

# ---------- Mail log for the app's statistics ----------
say "Mail log for the app: $MAIL_LOG"
LOG_OWNER=root
id syslog >/dev/null 2>&1 && LOG_OWNER=syslog
[ -f "$MAIL_LOG" ] || touch "$MAIL_LOG"
chown "$LOG_OWNER:www" "$MAIL_LOG"
chmod 0640 "$MAIL_LOG"
cat > /etc/rsyslog.d/40-hunario-mail.conf <<RSY
# Written by mailserver-install.sh: copy of the Postfix log that the app reads (group www).
if (\$programname startswith "postfix") then {
    action(type="omfile" file="$MAIL_LOG" template="RSYSLOG_FileFormat")
}
RSY
LOG_GROUP=$(stat -c %G /var/log)
SU_LINE=""
[ "$LOG_GROUP" = "root" ] || SU_LINE="    su root $LOG_GROUP"
cat > /etc/logrotate.d/hunario-mail <<ROT
$MAIL_LOG {
$SU_LINE
    daily
    rotate 14
    missingok
    notifempty
    compress
    delaycompress
    create 0640 $LOG_OWNER www
    postrotate
        /usr/lib/rsyslog/rsyslog-rotate >/dev/null 2>&1 || true
    endscript
}
ROT

# ---------- App settings ----------
say "Saving the mail server settings in $SITE/.env"
env_set MAIL_SERVER_HOSTNAME "$MAIL_HOST"
env_set MAIL_SERVER_IP "$SERVER_IP"
env_set MAIL_LOG_FILE "$MAIL_LOG"
env_set MAIL_DKIM_KEY_PATH "$DKIM_DIR"
env_set DOVEADM_API_URL "http://127.0.0.1:$DOVEADM_PORT/doveadm/v1"
env_set DOVEADM_API_KEY "$DOVEADM_KEY"
env_set MAIL_IMAP_MASTER_USER "$MASTER_USER"
env_set MAIL_IMAP_MASTER_PASSWORD "$MASTER_PASS"
chown www:www .env
chmod 640 .env
as_www artisan migrate --force --no-interaction
as_www artisan optimize --no-interaction >/dev/null
as_www artisan mail:sync-dkim || die "Could not write the DKIM keys to $DKIM_DIR (see the message above)."

# ---------- Scheduler (runs the mail jobs every minute, as www) ----------
CRON_LINE="* * * * * cd $SITE && $PHP -d disable_functions= artisan schedule:run >> /dev/null 2>&1"
CURRENT_CRON=$(crontab -u www -l 2>/dev/null || true)
if grep -qxF "$CRON_LINE" <<<"$CURRENT_CRON"; then
  echo "Scheduler cron for www is set."
else
  # Replaces an older schedule:run line too: aaPanel's PHP needs -d disable_functions= (proc_open).
  OTHER_LINES=$(grep -avF "artisan schedule:run" <<<"$CURRENT_CRON" || true)
  printf '%s\n%s\n' "$OTHER_LINES" "$CRON_LINE" | sed '/^$/d' | crontab -u www -
  echo "Set the scheduler cron for the www user."
fi
# A second scheduler running as root (crontab or an aaPanel Cron task; their .log files are skipped).
ROOT_CRON=$(crontab -l 2>/dev/null | grep -aF "artisan schedule:run" || true)
PANEL_CRON=$(grep -alF "artisan schedule:run" /www/server/cron/* 2>/dev/null | grep -vE '\.(log|disabled)$' || true)
[ -z "$ROOT_CRON" ] || warn "root's crontab also runs 'artisan schedule:run' (crontab -e as root). Remove that line: as root it creates files the site cannot write."
[ -z "$PANEL_CRON" ] || warn "An aaPanel Cron task also runs 'artisan schedule:run' as root ($(echo $PANEL_CRON)). Delete it in aaPanel > Cron: as root it creates files the site cannot write."

# ---------- Firewall ----------
say "Opening ports 25, 465, 587, 993"
if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
  for p in 25 465 587 993; do ufw allow "$p/tcp" >/dev/null; done
  echo "ufw: opened."
elif systemctl is-active --quiet firewalld 2>/dev/null; then
  for p in 25 465 587 993; do firewall-cmd --permanent --add-port="$p/tcp" >/dev/null; done
  firewall-cmd --reload >/dev/null
  echo "firewalld: opened."
else
  echo "No active ufw/firewalld found."
fi

# ---------- Start ----------
say "Starting the mail services"
systemctl enable -q rsyslog postfix dovecot rspamd
systemctl restart rsyslog
systemctl restart rspamd
systemctl restart dovecot || { journalctl -u dovecot -n 30 --no-pager; die "Dovecot did not start."; }
systemctl restart postfix || { journalctl -u postfix -n 30 --no-pager; die "Postfix did not start."; }
sleep 3

FAILED=""
for p in 25 587 465 993; do
  [ "$(listening "$p")" -gt 0 ] || FAILED="$FAILED $p"
done
API_CODE=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 \
  -H "Authorization: X-Dovecot-API $(printf '%s' "$DOVEADM_KEY" | base64 -w0)" \
  -H 'Content-Type: application/json' -d '[["who",{},"c0"]]' \
  "http://127.0.0.1:$DOVEADM_PORT/doveadm/v1" || true)
[ "$API_CODE" = "200" ] || FAILED="$FAILED doveadm-api(HTTP $API_CODE)"
[ "$(listening 11332)" -gt 0 ] || FAILED="$FAILED rspamd"
# Dovecot's MySQL login: an unknown address must be "unknown" (67), not a database error.
USER_RC=0
doveadm user "login-check@$DOMAIN" >/dev/null 2>&1 || USER_RC=$?
case "$USER_RC" in
  0|67) ;;
  *) FAILED="$FAILED dovecot-mysql($(doveadm user "login-check@$DOMAIN" 2>&1 | tail -1 || true))" ;;
esac

if [ -n "$FAILED" ]; then
  journalctl -u postfix -u dovecot -u rspamd -n 40 --no-pager || true
  die "Not answering:$FAILED. See the log lines above."
fi

env_set MAIL_SERVER_CONNECTED true
as_www artisan optimize --no-interaction >/dev/null
as_www artisan mail:sync-usage >/dev/null || true
bash "$SITE/deploy/mail-queue-install.sh" || warn "Admin > Email Queue is not set up (see the message above). Mail itself works."

PTR=$(getent hosts "$SERVER_IP" | awk '{print $2}' || true)

echo
echo "=================================================="
echo " MAIL SERVER OK: Postfix, Dovecot and Rspamd are running"
echo "--------------------------------------------------"
echo " Mail host   : $MAIL_HOST ($SERVER_IP)"
echo " Mail apps   : IMAP $MAIL_HOST:993 (SSL), SMTP $MAIL_HOST:587 (STARTTLS) or 465 (SSL)"
echo "               username = full email address, password = mailbox password"
echo " Status page : Admin panel > Mail Server"
if [ "$PTR" = "$MAIL_HOST" ]; then
  echo " PTR         : OK ($SERVER_IP -> $PTR)"
else
  echo " PTR         : ${PTR:-none}  ->  set it to $MAIL_HOST at your VPS provider (Hostinger: VPS > Settings)"
fi
echo " DNS         : Admin panel > Domains > $DOMAIN: add SPF, DKIM and DMARC, then Check DNS"
echo " Run again   : bash $SITE/deploy/mailserver-install.sh (keeps all mail)"
echo "=================================================="
