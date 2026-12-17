# Run with: bash aapanel-deploy.sh   (as root)
# Deploy or update this Laravel app on an aaPanel (Nginx) server.
#
# 1. Create the MySQL database yourself: aaPanel > Databases > Add database.
# 2. Run this script. It asks for the database name, username and password,
#    checks they work, writes .env, creates all tables and the admin account.
# Run it again any time to update the code: press Enter to keep saved values.
set -euo pipefail

# ===================== Settings =====================
DOMAIN="hunario.com"
SITE="/www/wwwroot/hunario.com"
REPO="https://github.com/knsoftic/emailseotool.git"
BRANCH="main"
APP_NAME="Hunario"
DEFAULT_ADMIN_EMAIL="admin@hunario.com"
# ====================================================

say() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
die() { printf '\n\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

# Questions are read from the keyboard (fd 3), even while this script is piped.
[ -r /dev/tty ] || die "No terminal found. Run this in aaPanel Terminal or SSH."
exec 3</dev/tty

[ "$(id -u)" -eq 0 ] || die "Run this as root."
[ -d "$SITE" ] || die "$SITE not found. First add the site $DOMAIN in aaPanel (Website > Add site, PHP 8.2 or newer)."
NGINX_CONF="/www/server/panel/vhost/nginx/$DOMAIN.conf"
[ -f "$NGINX_CONF" ] || die "$NGINX_CONF not found. This script is for aaPanel with Nginx."

# ---------- PHP: same version as the site ----------
PHPV=$(grep -m1 -oE 'enable-php-[0-9]+' "$NGINX_CONF" || true)
PHPV=${PHPV##*-}
[ -n "$PHPV" ] && [ "$PHPV" -ge 82 ] 2>/dev/null \
  || die "Set PHP 8.2 or newer for $DOMAIN in aaPanel (Website > $DOMAIN > PHP version), then run again."
PHP="/www/server/php/$PHPV/bin/php"
[ -x "$PHP" ] || die "$PHP not found."
php_cli() { "$PHP" -d disable_functions= -d memory_limit=-1 "$@"; }

MODS=$(php_cli -m)
for ext in pdo_mysql mbstring openssl tokenizer ctype fileinfo; do
  grep -qix "$ext" <<<"$MODS" \
    || die "PHP extension '$ext' is missing. aaPanel > App Store > PHP-${PHPV:0:1}.${PHPV:1} > Setting > Install extensions > $ext"
done

# ---------- Tools ----------
if ! command -v git >/dev/null 2>&1; then
  say "Installing git"
  if command -v apt-get >/dev/null 2>&1; then apt-get update -qq && apt-get install -y -qq git; else yum install -y -q git; fi
fi

COMPOSER=$(command -v composer || true)
if [ -z "$COMPOSER" ]; then
  say "Installing Composer"
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php_cli /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
  COMPOSER=/usr/local/bin/composer
fi
export COMPOSER_ALLOW_SUPERUSER=1
CV=$(php_cli "$COMPOSER" --version 2>/dev/null || true)
[[ $CV == *"version 2"* ]] || php_cli "$COMPOSER" self-update --2 --quiet

# ---------- Code ----------
cd "$SITE"
SAFE=$(git config --global --get-all safe.directory || true)
grep -qxF "$SITE" <<<"$SAFE" || git config --global --add safe.directory "$SITE"

if [ -d .git ]; then
  say "Updating code from GitHub"
  git fetch -q origin
  git reset -q --hard "origin/$BRANCH"
else
  # Only aaPanel's default files may be here: never overwrite an existing site.
  EXTRA=$(ls -A | grep -vxE '\.user\.ini|\.htaccess|index\.html|404\.html|\.well-known' || true)
  [ -z "$EXTRA" ] || die "$SITE already has other files:
$EXTRA
Move or delete them first. This script does not overwrite an existing site."
  say "Downloading code from GitHub"
  rm -f index.html 404.html .htaccess
  git init -q
  git remote add origin "$REPO"
  git fetch -q origin
  git checkout -q -f -B "$BRANCH" "origin/$BRANCH"
fi

# ---------- Database: you create it in aaPanel, the script asks for it ----------
ask() {         # ask VAR "Question" "default"
  local v=""
  printf '%s%s: ' "$2" "${3:+ [$3]}" >&2
  read -r -u 3 v || true
  printf -v "$1" '%s' "${v:-${3:-}}"
}
ask_secret() {  # ask_secret VAR "Question" "default (kept on Enter, never shown)"
  local v=""
  printf '%s: ' "$2" >&2
  read -r -s -u 3 v || true
  echo >&2
  printf -v "$1" '%s' "${v:-${3:-}}"
}
env_get() {     # value of KEY in .env, without quotes
  [ -f .env ] || return 0
  local v
  v=$(grep -m1 "^$1=" .env | cut -d= -f2- || true)
  v=${v#\"}; v=${v%\"}; v=${v#\'}; v=${v%\'}
  printf '%s' "$v"
}
env_set() {     # env_set KEY VALUE  (adds or replaces the line in .env)
  K="$1" V="$2" php_cli -r '
$f = ".env"; $k = getenv("K"); $line = $k . "=" . getenv("V");
$s = is_file($f) ? file_get_contents($f) : "";
$re = "/^" . preg_quote($k, "/") . "=.*$/m";
if (preg_match($re, $s)) { $s = preg_replace_callback($re, fn () => $line, $s, 1); }
else { $s = rtrim($s, "\n") . "\n" . $line . "\n"; }
file_put_contents($f, $s);'
}
db_php() {      # run PHP code with $db = PDO connection to the chosen database
  H="$DB_HOST" N="$DB_NAME" U="$DB_USER" P="$DB_PASS" php_cli -r '
$db = new PDO("mysql:host=" . getenv("H") . ";port=3306;dbname=" . getenv("N"), getenv("U"), getenv("P"),
              [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
'"$1"
}
db_check() {    # prints the error and fails when the details do not work
  H="$DB_HOST" N="$DB_NAME" U="$DB_USER" P="$DB_PASS" php_cli -r '
try { new PDO("mysql:host=" . getenv("H") . ";port=3306;dbname=" . getenv("N"), getenv("U"), getenv("P")); }
catch (Throwable $e) { echo $e->getMessage(); exit(1); }'
}

CUR_DB=$(env_get DB_DATABASE)
CUR_USER=$(env_get DB_USERNAME)
CUR_PASS=$(env_get DB_PASSWORD)
[ "$(env_get DB_CONNECTION)" = "mysql" ] || { CUR_DB=""; CUR_USER=""; CUR_PASS=""; }

say "Database details (create it first: aaPanel > Databases > Add database)"
DB_HOST=""
for try in 1 2 3 4 5; do
  ask DB_NAME "Database name" "$CUR_DB"
  ask DB_USER "Database username" "${CUR_USER:-$DB_NAME}"
  if [ -n "$CUR_PASS" ]; then
    ask_secret DB_PASS "Database password (Enter = keep the saved one)" "$CUR_PASS"
  else
    ask_secret DB_PASS "Database password"
  fi

  if [ -z "$DB_NAME" ] || [ -z "$DB_USER" ] || [ -z "$DB_PASS" ]; then
    echo "Database name, username and password are all required."
    continue
  fi
  case "$DB_NAME$DB_USER$DB_PASS" in
    *"'"*) echo "Please do not use the ' character."; continue ;;
  esac

  ERR=""
  for h in 127.0.0.1 localhost; do
    DB_HOST="$h"
    if ERR=$(db_check 2>&1); then break; fi
    DB_HOST=""
  done
  [ -n "$DB_HOST" ] && break
  echo "Could not connect: $ERR"
  echo "Check the name, username and password in aaPanel > Databases and try again."
done
[ -n "$DB_HOST" ] || die "Could not connect to the database after 5 tries."
echo "Connected to database '$DB_NAME' as '$DB_USER'."

# Refuse a database that already holds tables of some other app.
INFO=$(db_php '
$t = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo count($t), " ", in_array("migrations", $t) ? "yes" : "no";')
read -r TABLES HAS_MIGRATIONS <<<"$INFO"
if [ "$TABLES" -gt 0 ] && [ "$HAS_MIGRATIONS" = "no" ]; then
  die "Database '$DB_NAME' already has $TABLES tables from something else. Use a new, empty database."
fi

if [ ! -f .env ]; then
  say "Writing .env"
  cat > .env <<ENV
APP_NAME="$APP_NAME"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://$DOMAIN

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=$DB_HOST
DB_PORT=3306
DB_DATABASE='$DB_NAME'
DB_USERNAME='$DB_USER'
DB_PASSWORD='$DB_PASS'

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=database

MAIL_MAILER=log
MAIL_FROM_ADDRESS="noreply@$DOMAIN"
MAIL_FROM_NAME="$APP_NAME"

ADMIN_NAME="Admin"
ADMIN_EMAIL=$DEFAULT_ADMIN_EMAIL
ADMIN_PASSWORD=
ENV
else
  say "Saving database details in .env"
  env_set DB_CONNECTION mysql
  env_set DB_HOST "$DB_HOST"
  env_set DB_PORT 3306
  env_set DB_DATABASE "'$DB_NAME'"
  env_set DB_USERNAME "'$DB_USER'"
  env_set DB_PASSWORD "'$DB_PASS'"
fi
chmod 640 .env

# ---------- Mail server settings for the admin panel's DNS guide ----------
# Only filled when missing, so values you change in .env are kept.
if [ -z "$(env_get MAIL_SERVER_HOSTNAME)" ]; then
  env_set MAIL_SERVER_HOSTNAME "mail.$DOMAIN"
fi
if [ -z "$(env_get MAIL_SERVER_IP)" ]; then
  # Route lookup only: no network traffic. Private (NAT) addresses are skipped.
  SERVER_IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for (i = 1; i < NF; i++) if ($i == "src") print $(i + 1)}' | head -n1 || true)
  case "$SERVER_IP" in
    ""|10.*|127.*|192.168.*|172.1[6-9].*|172.2[0-9].*|172.3[01].*)
      echo "Could not detect the public server IP: set MAIL_SERVER_IP in $SITE/.env for the DNS guide." ;;
    *)
      env_set MAIL_SERVER_IP "$SERVER_IP" ;;
  esac
fi

# ---------- Laravel: packages, tables, admin ----------
say "Installing PHP packages"
php_cli "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress </dev/null

if grep -q '^APP_KEY=$' .env; then
  php_cli artisan key:generate --force --no-interaction
fi
php_cli artisan config:clear --no-interaction

say "Creating database tables"
php_cli artisan migrate --force --no-interaction

ADMIN_CREATED=0
ADMIN_GENERATED=0
ADMINS=$(db_php 'echo $db->query("SELECT COUNT(*) FROM admins")->fetchColumn();')
if [ "$ADMINS" = "0" ]; then
  say "Admin account"
  ask ADMIN_EMAIL "Admin email" "$DEFAULT_ADMIN_EMAIL"
  ADMIN_PASS=""
  for try in 1 2 3; do
    ask_secret ADMIN_PASS "Admin password (min 8 characters, Enter = make one for me)"
    if [ -z "$ADMIN_PASS" ]; then
      ADMIN_PASS=$(php_cli -r 'echo bin2hex(random_bytes(8));')
      ADMIN_GENERATED=1
    fi
    [ "${#ADMIN_PASS}" -ge 8 ] && break
    echo "Password is too short."
    ADMIN_PASS=""
  done
  [ -n "$ADMIN_PASS" ] || die "No valid admin password given."

  # Passed as environment variables only: the admin password is never written to disk.
  SEED_OUT=$(ADMIN_NAME="Admin" ADMIN_EMAIL="$ADMIN_EMAIL" ADMIN_PASSWORD="$ADMIN_PASS" \
    php_cli artisan db:seed --force --no-interaction --no-ansi)
  echo "$SEED_OUT"
  if [[ $SEED_OUT == *"Admin created"* ]]; then ADMIN_CREATED=1; fi
else
  echo "Admin account already exists, skipped."
fi

# ---------- Cache + permissions ----------
say "Caching config, routes and views"
php_cli artisan optimize --no-interaction

say "Setting file permissions"
chown -R www:www "$SITE" 2>/dev/null || true   # aaPanel locks .user.ini, that one is skipped
chmod -R ug+rwX storage bootstrap/cache
chmod 640 .env

# ---------- Nginx: document root = public ----------
say "Pointing $DOMAIN to $SITE/public"
SITE_RE=${SITE//./\\.}
NGINX_CHANGED=0
if ! grep -qE "^\s*root\s+$SITE_RE/public;" "$NGINX_CONF"; then
  cp "$NGINX_CONF" "$NGINX_CONF.bak"
  sed -i -E "s#^(\s*root\s+)$SITE_RE/?;#\1$SITE/public;#" "$NGINX_CONF"
  grep -qE "^\s*root\s+$SITE_RE/public;" "$NGINX_CONF" \
    || die "Could not change the root in $NGINX_CONF. In aaPanel set Website > $DOMAIN > Site directory > Running directory = /public"
  NGINX_CHANGED=1
fi

REWRITE="/www/server/panel/vhost/rewrite/$DOMAIN.conf"
cat > "$REWRITE" <<'NGX'
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
NGX
grep -qF "rewrite/$DOMAIN.conf" "$NGINX_CONF" \
  || echo "WARNING: $NGINX_CONF does not include $REWRITE. In aaPanel choose URL rewrite > laravel5."

# aaPanel's anti-XSS (open_basedir) lives in the site's .user.ini; keep it working for /public.
if [ -f "$SITE/.user.ini" ] && [ ! -f public/.user.ini ]; then
  printf 'open_basedir=%s/:/tmp/\n' "$SITE" > public/.user.ini
fi

# Old aaPanel versions also force open_basedir=$document_root in fastcgi.conf, which blocks Laravel.
FCGI=/www/server/nginx/conf/fastcgi.conf
if grep -qE '^\s*fastcgi_param\s+PHP_ADMIN_VALUE\s+"open_basedir=\$document_root' "$FCGI" 2>/dev/null; then
  cp "$FCGI" "$FCGI.bak"
  sed -i -E 's/^(\s*fastcgi_param\s+PHP_ADMIN_VALUE\s+"open_basedir=\$document_root)/#\1/' "$FCGI"
  echo "NOTE: turned off the global open_basedir line in $FCGI (backup: $FCGI.bak). Each site's .user.ini still protects it."
fi

NGINX_BIN=/www/server/nginx/sbin/nginx
if ! "$NGINX_BIN" -t >/dev/null 2>&1; then
  "$NGINX_BIN" -t || true
  if [ "$NGINX_CHANGED" = 1 ]; then cp "$NGINX_CONF.bak" "$NGINX_CONF"; fi
  die "Nginx config test failed. The old site config was restored."
fi
if [ -x /etc/init.d/nginx ]; then /etc/init.d/nginx reload >/dev/null; else "$NGINX_BIN" -s reload; fi
if [ -x "/etc/init.d/php-fpm-$PHPV" ]; then "/etc/init.d/php-fpm-$PHPV" reload >/dev/null 2>&1 || true; fi

# ---------- Check ----------
say "Checking the site"
sleep 2
CODE=$(curl -s -o /dev/null -w '%{http_code}' -k -L --max-time 20 \
  --resolve "$DOMAIN:80:127.0.0.1" --resolve "$DOMAIN:443:127.0.0.1" "http://$DOMAIN/login" || true)

echo
echo "=================================================="
if [ "$CODE" = "200" ]; then
  echo " DEPLOY OK: login page answered with HTTP 200"
else
  echo " WARNING: login page answered with HTTP $CODE"
  echo " Last lines of storage/logs/laravel.log:"
  tail -n 15 storage/logs/laravel.log 2>/dev/null || echo " (no Laravel log)"
fi
echo "--------------------------------------------------"
echo " User login  : http://$DOMAIN/login"
echo " Admin login : http://$DOMAIN/admin/login"
echo " Mail DNS    : Admin panel > Domains > Add domain shows the records to add"
echo " SSL         : aaPanel > Website > $DOMAIN > SSL > Let's Encrypt, then Force HTTPS"
echo " Database    : $DB_NAME  (user: $DB_USER)"
if [ "$ADMIN_CREATED" = 1 ]; then
  echo " Admin       : $ADMIN_EMAIL"
  if [ "$ADMIN_GENERATED" = 1 ]; then
    echo " Password    : $ADMIN_PASS   (shown only now: log in and change it)"
  else
    echo " Password    : the one you typed"
  fi
fi
echo " Update      : bash /root/deploy-hunario.sh"
echo "=================================================="
