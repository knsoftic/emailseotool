#!/usr/bin/env bash
# Run with: bash /www/wwwroot/hunario.com/deploy/mail-queue-install.sh   (as root)
#
# Installs the program behind Admin > Email Queue: it sets the sending speed the
# admin chose, pauses the line while port 25 is closed, and writes every few
# seconds what is waiting for the admin panel (see deploy/mail-queue-agent.py).
# Safe to run again, for example after an update of the app.
set -euo pipefail

SITE="/www/wwwroot/hunario.com"
AGENT="/usr/local/sbin/hunario-mail-queue"
CRON="/etc/cron.d/hunario-mail-queue"

die() { printf '\n\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Run this as root."
command -v postqueue >/dev/null 2>&1 || die "Postfix is not installed. Run deploy/mailserver-install.sh first."
command -v python3 >/dev/null 2>&1 || die "python3 is missing: apt-get install python3"
[ -f "$SITE/deploy/mail-queue-agent.py" ] || die "$SITE/deploy/mail-queue-agent.py not found. Update the app first."

# One connection per email: more of them only use up what the provider allows.
postconf -e "smtp_mx_address_limit = 1" "smtp_mx_session_limit = 1"
postfix reload >/dev/null 2>&1 || true

# A copy that only root can change.
install -m 0755 -o root -g root "$SITE/deploy/mail-queue-agent.py" "$AGENT"
install -d -m 0700 -o root -g root /var/lib/hunario-queue

cat > "$CRON" <<CRONFILE
# Written by mail-queue-install.sh: speed and state of the outgoing mail line.
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * root /usr/bin/python3 -I $AGENT 2>&1 | logger -t hunario-mail-queue
CRONFILE
chmod 0644 "$CRON"

runuser -u www -- rm -f "$SITE/storage/app/private/mail-queue/status.json"
# A run that cron started may still be busy (up to a minute): it writes the file then.
for try in 1 2 3 4 5 6 7; do
  /usr/bin/python3 -I "$AGENT" --once || die "The first run failed (see the message above)."
  [ -s "$SITE/storage/app/private/mail-queue/status.json" ] && break
  sleep 10
done
[ -s "$SITE/storage/app/private/mail-queue/status.json" ] || die "No status file was written."

echo "EMAIL QUEUE OK: see Admin panel > Email Queue"
