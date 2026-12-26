#!/usr/bin/env python3
"""
Looks after the outgoing mail line of this server, as root. Cron starts it every
minute; it then makes a round every ROUND_SECONDS until the next one starts, so
the admin panel can show each email as it goes out.
Installed by deploy/mail-queue-install.sh as /usr/local/sbin/hunario-mail-queue
(a copy: root never runs a file the web user can change).

- Sets the speed the admin chose (Admin > Email Queue): Postfix waits
  60 / speed seconds between two emails.
- Watches port 25. The hosting provider closes it for a while when it sees too
  many connections, and trying on keeps it closed. So after a few connections in
  a row without an answer the line pauses, port 25 is tested with a single
  connection every quarter of an hour, and the line goes on once it is open.
  Nothing is lost meanwhile: the emails stay in Postfix's queue.
- Writes what is waiting, the speed and the state of port 25 to a file the admin
  panel reads.

Everything inside the site's folder is read and written as the web user, so a
link placed there cannot lead root to another file.
"""

import datetime
import fcntl
import json
import math
import os
import re
import socket
import subprocess
import sys
import time

SITE = "/www/wwwroot/hunario.com"
WEB_USER = "www"
MAIL_LOG = "/var/log/hunario-mail.log"
STATE_DIR = "/var/lib/hunario-queue"
SHARED_DIR = SITE + "/storage/app/private/mail-queue"

MAX_PER_MINUTE = 5          # what the provider allows (Hostinger VPS: 5 a minute)
CLOSED_AFTER = 3            # connections in a row without an answer = port 25 is closed
PAUSE = 15 * 60             # quiet time before port 25 is tested again
LONG_PAUSE = 30 * 60        # the same after LONG_AFTER tests that found it closed
LONG_AFTER = 4
IDLE_TEST = 30 * 60         # with no email to send, test port 25 this often
TEST_HOST = "gmail-smtp-in.l.google.com"
LOG_BYTES = 12 * 1024 * 1024
ROUND_SECONDS = 10
RUN_SECONDS = 48            # the last round of a run starts before this
MAX_MESSAGES = 1000

ATTEMPT = re.compile(
    r"^(?P<at>\d{4}-\d\d-\d\dT\S+) \S+ postfix/smtp\[\d+\]: \w+: to=<[^>]*>,(?: orig_to=<[^>]*>,)? "
    r"relay=(?P<relay>[^,]+),.*? status=(?P<status>\w+) \((?P<reply>.*)\)\s*$"
)
CONNECT = re.compile(r"connect to ([^\[\s]+)\[[^\]]*\]:25: (.*)$")


# ---------- Postfix ----------

def run(command, **options):
    return subprocess.run(command, capture_output=True, text=True, errors="replace", timeout=60, **options)


def setting(name):
    return run(["postconf", "-hx", name]).stdout.strip()


def change(*settings):
    """Postfix settings as "name = value", or "name" to go back to the default."""
    for item in settings:
        done = run(["postconf", "-e", item] if "=" in item else ["postconf", "-X", item])
        if done.returncode != 0:
            raise RuntimeError("postconf: " + done.stderr.strip())
    done = run(["postfix", "reload"])
    if done.returncode != 0:
        raise RuntimeError("postfix reload: " + done.stderr.strip())


def seconds(value):
    """"17s" -> 17, "1m" -> 60; None when it is not a time."""
    found = re.fullmatch(r"(\d+)\s*([smhd]?)", value.strip())
    if not found:
        return None
    return int(found[1]) * {"": 1, "s": 1, "m": 60, "h": 3600, "d": 86400}[found[2]]


def paused():
    return "smtp" in re.split(r"[\s,]+", setting("defer_transports"))


def queue():
    messages = []
    for line in run(["postqueue", "-j"]).stdout.splitlines():
        try:
            item = json.loads(line)
        except ValueError:
            continue
        recipients = item.get("recipients") or []
        reasons = [r.get("delay_reason", "") for r in recipients if r.get("delay_reason")]
        messages.append({
            "id": str(item.get("queue_id", "")),
            "name": str(item.get("queue_name", "")),
            "at": int(item.get("arrival_time", 0)),
            "size": int(item.get("message_size", 0)),
            "from": str(item.get("sender", "")).lower(),
            "to": [str(r.get("address", "")) for r in recipients[:5]],
            "recipients": len(recipients),
            "reason": reasons[0][:300] if reasons else "",
        })
    messages.sort(key=lambda m: m["at"])
    return messages


# ---------- Log ----------

def tail(path, limit):
    """The whole lines among the last bytes of a file, and where in the file they end."""
    try:
        with open(path, "rb") as file:
            inode, size = os.fstat(file.fileno()).st_ino, file.seek(0, os.SEEK_END)
            start = max(0, size - limit)
            file.seek(start)
            data = file.read(size - start)
    except OSError:
        return [], None
    data = data[:data.rfind(b"\n") + 1]  # Postfix may still be writing the last line
    lines = data.decode("utf-8", "replace").splitlines()
    return lines[1:] if start > 0 else lines, (inode, start + len(data))


def outcome(relay, status, reply):
    """
    What one delivery says about port 25: "sent", "answered" (the other server
    replied, so the port is open), "closed" (no answer to the connection), or
    None (it says nothing: no such domain, refused by that one server, ...).
    """
    if status == "sent":
        return "sent", relay.split("[")[0]
    found = CONNECT.search(reply)
    if found:
        silent = re.search(r"timed out|unreachable|No route", found[2])
        return ("closed" if silent else None), found[1]
    if " said: " in reply:
        return "answered", relay.split("[")[0]
    return None, relay.split("[")[0]


def read_attempts(lines):
    result = []
    for line in lines:
        if "postfix/smtp[" not in line:
            continue
        found = ATTEMPT.match(line)
        if not found:
            continue
        try:
            at = datetime.datetime.fromisoformat(found["at"].replace("Z", "+00:00")).timestamp()
        except ValueError:
            continue
        kind, host = outcome(found["relay"], found["status"], found["reply"])
        result.append((at, kind, host))
    return result


class Log:
    """The tries of Postfix: the whole log once, afterwards only its new lines."""

    def __init__(self):
        self.tries = []
        self.place = None

    def attempts(self):
        new = self.new_lines() if self.place else None
        if new is None:
            lines, self.place = tail(MAIL_LOG, LOG_BYTES)
            self.tries = read_attempts(tail(MAIL_LOG + ".1", LOG_BYTES)[0] + lines)
        else:
            self.tries += read_attempts(new)
        return self.tries

    def new_lines(self):
        """None when the log was replaced (every night) and has to be read again."""
        try:
            with open(MAIL_LOG, "rb") as file:
                inode, size = os.fstat(file.fileno()).st_ino, file.seek(0, os.SEEK_END)
                if inode != self.place[0] or size < self.place[1]:
                    return None
                file.seek(self.place[1])
                data = file.read(size - self.place[1])
        except OSError:
            return None
        data = data[:data.rfind(b"\n") + 1]
        self.place = (inode, self.place[1] + len(data))
        return data.decode("utf-8", "replace").splitlines()


# ---------- Port 25 ----------

def port_open():
    """One connection to a mail server that always answers (IPv4, like Postfix here)."""
    try:
        address = socket.getaddrinfo(TEST_HOST, 25, socket.AF_INET, socket.SOCK_STREAM)[0][4]
        with socket.create_connection(address, timeout=8) as connection:
            connection.settimeout(8)
            if not connection.recv(200).startswith(b"220"):
                return False
            connection.sendall(b"QUIT\r\n")
            return True
    except OSError:
        return False


def closed_in_a_row(tries, since):
    count = 0
    for at, kind, _ in reversed(tries):
        if at < since or kind in ("sent", "answered"):
            break
        if kind == "closed":
            count += 1
    return count


def look_after_line(state, tries, now):
    """Pauses or resumes the line and returns what the panel shows about port 25."""
    pause = state.get("pause")
    is_paused = paused()

    if pause and not is_paused:
        # Somebody let the line go on by hand.
        pause = None
        state["since"] = now

    if pause:
        if now >= pause["next_test"]:
            if port_open():
                change("defer_transports")
                run(["postqueue", "-f"])
                state["since"] = now
                state["test"] = {"at": now, "open": True}
                pause = None
                is_paused = False
            else:
                pause["tests"] += 1
                pause["from"] = now
                pause["next_test"] = now + (LONG_PAUSE if pause["tests"] >= LONG_AFTER else PAUSE)
                state["test"] = {"at": now, "open": False}
    elif not is_paused and closed_in_a_row(tries, state.get("since", 0)) >= CLOSED_AFTER:
        change("defer_transports = smtp")
        pause = {"since": now, "from": now, "next_test": now + PAUSE, "tests": 0}
        is_paused = True

    state["pause"] = pause

    telling = [t for t in tries if t[1] is not None]
    last = telling[-1] if telling else None
    test = state.get("test")

    if not is_paused and (last is None or last[0] < now - IDLE_TEST) and (test is None or test["at"] < now - IDLE_TEST):
        test = state["test"] = {"at": now, "open": port_open()}

    if pause:
        port = "closed"
    elif test and (last is None or test["at"] > last[0]):
        port = "open" if test["open"] else "closed"
    elif last is None:
        port = "unknown"
    elif last[1] == "closed":
        port = "closed" if closed_in_a_row(tries, 0) >= CLOSED_AFTER else "open"
    else:
        port = "open"

    def latest(*kinds):
        found = [t for t in telling if t[1] in kinds]
        return {"at": int(found[-1][0]), "host": found[-1][2]} if found else None

    return {
        "port": port,
        "checked_at": int(max([t["at"] for t in [test] if t] + ([last[0]] if last else []) + [0])) or None,
        "paused": is_paused,
        "paused_by": None if not is_paused else ("agent" if pause else "hand"),
        "paused_since": int(pause["since"]) if pause else None,
        "wait_from": int(pause.get("from", pause["since"])) if pause else None,
        "next_test": int(pause["next_test"]) if pause else None,
        "last_sent": latest("sent"),
        "last_closed": latest("closed"),
    }


# ---------- Speed ----------

def look_after_speed(wanted):
    """Applies the admin's speed; without one Postfix's own setting stays."""
    delay = seconds(setting("smtp_transport_rate_delay"))
    if wanted is not None:
        needed = math.ceil(60 / wanted)
        if delay != needed:
            change("smtp_transport_rate_delay = %ds" % needed)
            delay = needed
    return {"per_minute": max(1, 60 // delay) if delay else None, "delay": delay or 0}


def pace(tries, since, delay):
    """Seconds from one email to the next: what the last ones took, else a guess."""
    times = [at for at, _, _ in tries[-12:] if at >= since]
    gaps = sorted(b - a for a, b in zip(times, times[1:]) if 1 <= b - a <= max(60, 4 * delay))
    return round(gaps[len(gaps) // 2] if len(gaps) >= 3 else delay + 5)


def by_hour(tries, now):
    """The last 24 hours, the running one last: emails sent and tries without an answer."""
    start = datetime.datetime.fromtimestamp(now).replace(minute=0, second=0, microsecond=0).timestamp()
    hours = [{"at": int(start - 3600 * back), "sent": 0, "closed": 0} for back in range(23, -1, -1)]
    for at, kind, _ in tries:
        place = 23 - math.floor((start + 3600 - at) / 3600)
        if 0 <= place <= 23 and kind in ("sent", "closed"):
            hours[place][kind] += 1
    return hours


# ---------- Files ----------

def wanted_speed():
    done = run(["head", "-c", "200", SHARED_DIR + "/wanted.json"], user=WEB_USER, group=WEB_USER, extra_groups=[])
    try:
        value = json.loads(done.stdout)["per_minute"]
    except (ValueError, KeyError, TypeError):
        return None
    return value if type(value) is int and 1 <= value <= MAX_PER_MINUTE else None


def publish(status):
    script = 'umask 027; mkdir -p "$1" && cat > "$1/status.json.tmp" && mv -f "$1/status.json.tmp" "$1/status.json"'
    done = run(["sh", "-c", script, "sh", SHARED_DIR], input=json.dumps(status),
               user=WEB_USER, group=WEB_USER, extra_groups=[])
    if done.returncode != 0:
        raise RuntimeError("status file: " + done.stderr.strip())


def load_state():
    try:
        with open(STATE_DIR + "/state.json") as file:
            state = json.load(file)
            return state if isinstance(state, dict) else {}
    except (OSError, ValueError):
        return {}


def save_state(state):
    path = STATE_DIR + "/state.json"
    with open(path + ".tmp", "w") as file:
        json.dump(state, file)
    os.replace(path + ".tmp", path)


# ---------- One round ----------

def round_trip(state, now, log):
    tries = log.attempts()
    messages = queue()
    line = look_after_line(state, tries, now)
    speed = look_after_speed(wanted_speed())

    # How the line grew or shrank: compared with the count of an hour ago.
    history = [h for h in state.get("history", []) if h[0] >= now - 3900]
    if not history or history[-1][0] <= now - 55:
        history.append([int(now), len(messages)])
    state["history"] = history
    hour_ago = [h for h in history if h[0] <= now - 3300]

    by_domain = {}
    for message in messages:
        domain = message["from"].rpartition("@")[2]
        by_domain[domain] = by_domain.get(domain, 0) + 1

    midnight = datetime.datetime.fromtimestamp(now).replace(hour=0, minute=0, second=0, microsecond=0).timestamp()
    sent = [at for at, kind, _ in tries if kind == "sent"]

    return {
        "at": int(now),
        "line": line,
        "speed": speed,
        "pace": pace(tries, state.get("since", 0), speed["delay"]),
        "latest": [{"at": int(at), "kind": kind or "other", "host": host} for at, kind, host in tries[:-9:-1]],
        "hours": by_hour(tries, now),
        "sent": {
            "ten_minutes": sum(at >= now - 600 for at in sent),
            "hour": sum(at >= now - 3600 for at in sent),
            "today": sum(at >= midnight for at in sent),
        },
        "queue": {
            "total": len(messages),
            "change_hour": len(messages) - hour_ago[-1][1] if hour_ago else None,
            "by_domain": by_domain,
            "messages": messages[:MAX_MESSAGES],
        },
    }


def main():
    os.makedirs(STATE_DIR, mode=0o700, exist_ok=True)
    lock = open(STATE_DIR + "/lock", "w")
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        return 0  # the last round is still busy

    state, log, started = load_state(), Log(), time.monotonic()
    while True:
        try:
            status = round_trip(state, time.time(), log)
        finally:
            save_state(state)
        publish(status)

        if "--once" in sys.argv or time.monotonic() - started + ROUND_SECONDS > RUN_SECONDS:
            return 0
        time.sleep(ROUND_SECONDS)


if __name__ == "__main__":
    sys.exit(main())
