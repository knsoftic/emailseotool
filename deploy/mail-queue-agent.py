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
- Does what the two buttons on that page ask for: test port 25 now, or restart
  Postfix. Only these two, and not more often than CHECK_GAP and RESTART_GAP.
- Writes what is waiting, when each email is tried next, the speed and the state
  of port 25 to a file the admin panel reads.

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
SPOOL = "/var/spool/postfix"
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
RUN_SECONDS = 58            # a run listens this long; the next one waits until it is done
CHECK_GAP = 60              # tests of port 25 by button: each one counts for the provider
RESTART_GAP = 5 * 60        # restarts of Postfix by button
ASK_SECONDS = 120           # older than this, a request is not done any more
MAX_MESSAGES = 1000

ATTEMPT = re.compile(
    r"^(?P<at>\d{4}-\d\d-\d\dT\S+) \S+ postfix/smtp\[\d+\]: \w+: to=<[^>]*>,(?: orig_to=<[^>]*>,)? "
    r"relay=(?P<relay>[^,]+),.*? status=(?P<status>\w+) \((?P<reply>.*)\)\s*$"
)
CONNECT = re.compile(r"connect to ([^\[\s]+)\[[^\]]*\]:25: (.*)$")
TAKEN_UP = re.compile(r"^(?P<at>\S+) \S+ postfix/qmgr\[\d+\]: (?P<id>\w+): from=.*\(queue active\)$")
PUT_OFF = re.compile(r"^\S+ \S+ postfix/smtp\[\d+\]: (?P<id>\w+): to=.*? status=deferred \((?P<reply>.*)\)\s*$")
STARTED = re.compile(r"^(?P<at>\S+) \S+ postfix/master\[\d+\]: (?:reload|daemon started) -- ")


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


def due_times():
    """From when on Postfix may try each deferred email again: it keeps that as the time of the file."""
    times = {}
    for folder, _, names in os.walk(SPOOL + "/deferred"):
        for name in names:
            try:
                times[name] = os.lstat(os.path.join(folder, name)).st_mtime
            except OSError:
                pass  # taken up a moment ago
    return times


def next_look(due, seen, every, now):
    """When Postfix next goes through the deferred emails and takes one up that is due."""
    due = max(due, now - 3)  # it may be at it right now
    if seen is None:
        return due + every
    return seen + math.ceil((due - seen) / every) * every


def plan(messages, due, log, last, pace, every, now):
    """
    Sets "next" of each email: about when its next try is through. Postfix takes a
    deferred email up at its first look after the time of its file, and leaves the
    pause of the chosen speed before every try, also when nothing else goes out.
    """
    def taken_up(message):
        if message["id"] in due:
            return next_look(due[message["id"]], log.looked, every, now)
        return log.taken_up.get(message["id"], now)

    at = last
    for ready, message in sorted(((taken_up(m), m) for m in messages if m["name"] != "hold"), key=lambda pair: pair[0]):
        at = max(max(at, ready) + pace, now)
        message["next"] = int(at)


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


def moment(text):
    """The time at the start of a log line; None when it is not one."""
    try:
        return datetime.datetime.fromisoformat(text.replace("Z", "+00:00")).timestamp()
    except ValueError:
        return None


def read_attempts(lines):
    result = []
    for line in lines:
        if "postfix/smtp[" not in line:
            continue
        found = ATTEMPT.match(line)
        if not found:
            continue
        at = moment(found["at"])
        if at is None:
            continue
        kind, host = outcome(found["relay"], found["status"], found["reply"])
        result.append((at, kind, host))
    return result


class Log:
    """What Postfix does: the whole log once, afterwards only its new lines."""

    def __init__(self):
        self.place = None
        self.forget()

    def forget(self):
        self.tries = []
        self.taken_up = {}  # id of an email: when Postfix took it up last
        self.put_off = {}   # id of an email: why its last try failed
        self.looked = None  # when Postfix last went through the deferred emails, as far as the log tells

    def attempts(self):
        new = self.new_lines() if self.place else None
        if new is None:
            new, self.place = tail(MAIL_LOG, LOG_BYTES)
            new = tail(MAIL_LOG + ".1", LOG_BYTES)[0] + new
            self.forget()
        self.read(new)
        return self.tries

    def read(self, lines):
        self.tries += read_attempts(lines)
        for line in lines:
            if line.endswith("(queue active)"):
                found = TAKEN_UP.match(line)
                at = moment(found["at"]) if found else None
                if at is None:
                    continue
                self.taken_up[found["id"]] = at
                if found["id"] in self.put_off:
                    self.looked = at  # only such a look brings a deferred email back
            elif " status=deferred " in line:
                found = PUT_OFF.match(line)
                if found:
                    self.put_off[found["id"]] = found["reply"]
            elif "postfix/master[" in line:
                found = STARTED.match(line)
                if found:
                    self.looked = moment(found["at"]) or self.looked  # the first look is right at the start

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

def test_port(state, now):
    """Tests port 25 and keeps the answer."""
    state["test"] = {"at": now, "open": port_open()}
    return state["test"]["open"]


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


def look_after_line(state, tries, now, check=False):
    """
    Pauses or resumes the line and returns what the panel shows about port 25.
    With check, port 25 is tested now instead of at its next turn.
    """
    pause = state.get("pause")
    is_paused = paused()

    if pause and not is_paused:
        # Somebody let the line go on by hand.
        pause = None
        state["since"] = now

    if pause:
        if check or now >= pause["next_test"]:
            if test_port(state, now):
                change("defer_transports")
                run(["postqueue", "-f"])
                state["since"] = now
                pause = None
                is_paused = False
            else:
                pause["tests"] += 0 if check else 1
                pause["from"] = now
                pause["next_test"] = now + (LONG_PAUSE if pause["tests"] >= LONG_AFTER else PAUSE)
            check = False
    elif not is_paused and not check and closed_in_a_row(tries, state.get("since", 0)) >= CLOSED_AFTER:
        change("defer_transports = smtp")
        pause = {"since": now, "from": now, "next_test": now + PAUSE, "tests": 0}
        is_paused = True

    state["pause"] = pause

    telling = [t for t in tries if t[1] is not None]
    last = telling[-1] if telling else None
    test = state.get("test")

    if not is_paused:
        if test and not test["open"] and (last is None or test["at"] > last[0]):
            # One test without an answer can be chance: ask again before long.
            check = check or now >= test["at"] + PAUSE
        else:
            check = check or max(last[0] if last else 0, test["at"] if test else 0) < now - IDLE_TEST
    if check:
        if test_port(state, now):
            state["since"] = now
        test = state["test"]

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

    wait_from, next_test = None, None
    if pause:
        wait_from, next_test = pause.get("from", pause["since"]), pause["next_test"]
    elif port == "closed" and not is_paused and test and not test["open"]:
        wait_from, next_test = test["at"], test["at"] + PAUSE

    def latest(*kinds):
        found = [t for t in telling if t[1] in kinds]
        return {"at": int(found[-1][0]), "host": found[-1][2]} if found else None

    return {
        "port": port,
        "checked_at": int(max([t["at"] for t in [test] if t] + ([last[0]] if last else []) + [0])) or None,
        "paused": is_paused,
        "paused_by": None if not is_paused else ("agent" if pause else "hand"),
        "paused_since": int(pause["since"]) if pause else None,
        "wait_from": int(wait_from) if wait_from else None,
        "next_test": int(next_test) if next_test else None,
        "last_sent": latest("sent"),
        "last_closed": latest("closed"),
    }


# ---------- The buttons in the panel ----------

def ask_mark():
    """Changes when the panel asks for something. Only looks at the name, never into the file."""
    try:
        found = os.lstat(SHARED_DIR + "/ask.json")
        return found.st_ino, found.st_mtime_ns
    except OSError:
        return None


def asked(state, now):
    """The request the panel wrote, once and only while it is fresh; else None."""
    done = run(["head", "-c", "300", SHARED_DIR + "/ask.json"], user=WEB_USER, group=WEB_USER, extra_groups=[])
    try:
        ask = json.loads(done.stdout)
        number, action, at = ask["id"], ask["action"], ask["at"]
    except (ValueError, KeyError, TypeError):
        return None
    if type(number) is not str or not re.fullmatch(r"[0-9a-f]{16}", number) or action not in ("check", "restart"):
        return None
    if type(at) is not int or not now - ASK_SECONDS <= at <= now + 5 or number == (state.get("answer") or {}).get("id"):
        return None
    return {"id": number, "action": action}


def running():
    """Is Postfix up? Its master process writes its number to a file."""
    try:
        with open("/var/spool/postfix/pid/master.pid") as file:
            number = int(file.read())
        with open("/proc/%d/comm" % number) as file:
            return file.read().strip() == "master"
    except (OSError, ValueError):
        return False


def restart(state, now):
    """Restarts Postfix. Emails in the queue stay on the disk."""
    if now - state.get("restarted", 0) < RESTART_GAP:
        return "too_soon"
    try:
        # With a mistake in its settings Postfix would stop and not come back.
        if run(["postfix", "check"]).returncode != 0:
            return "bad_settings"
        state["restarted"] = now
        print("restarting Postfix: asked for in the admin panel", flush=True)
        run(["systemctl", "restart", "postfix"])
    except subprocess.TimeoutExpired:
        pass  # what counts is whether it runs
    for _ in range(10):
        if running():
            return "done"
        time.sleep(1)
    return "failed"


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
    """
    Seconds from one email to the next: what the last ones took, else a guess.
    Longer gaps are left out: then there was nothing to send.
    """
    times = [at for at, _, _ in tries[-12:] if at >= since]
    gaps = sorted(b - a for a, b in zip(times, times[1:]) if 1 <= b - a <= delay + 45)
    return round(gaps[len(gaps) // 2] if len(gaps) >= 3 else delay + 5)


def was_tried(message):
    return message["reason"] != "" and "deferred transport" not in message["reason"]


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
    ask, check = asked(state, now), False
    if ask:
        # Noted before it is done: whatever goes wrong, nothing is done twice.
        state["answer"] = {**ask, "at": int(now), "result": "failed"}
        save_state(state)
        if ask["action"] == "restart":
            state["answer"]["result"] = restart(state, now)
            now = time.time()
        check = now - (state.get("test") or {}).get("at", 0) >= CHECK_GAP

    tries = log.attempts()
    line = look_after_line(state, tries, now, check)
    if ask:
        if ask["action"] == "check":
            state["answer"]["result"] = "open" if state["test"]["open"] else "closed"
        elif state["answer"]["result"] == "done" and line["port"] == "open" and not line["paused"]:
            run(["postqueue", "-f"])
        state["answer"]["at"] = int(time.time())
    messages = queue()
    speed = look_after_speed(wanted_speed())
    rhythm = pace(tries, state.get("since", 0), speed["delay"])
    for message in messages:
        if not message["reason"]:
            # Postfix does not tell the reason of an email it has taken up again.
            message["reason"] = log.put_off.get(message["id"], "")[:300]
    if not line["paused"]:
        every = seconds(setting("queue_run_delay")) or 300
        plan(messages, due_times(), log, tries[-1][0] if tries else 0, rhythm, every, now)
    coming = sorted((m for m in messages if "next" in m), key=lambda m: m["next"])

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
        "service": {"running": running()},
        "answer": state.get("answer"),
        # From when on each button does something again.
        "free": {
            "check": int((state.get("test") or {}).get("at", 0)) + CHECK_GAP,
            "restart": int(state.get("restarted", 0)) + RESTART_GAP,
        },
        "line": line,
        "speed": speed,
        "pace": rhythm,
        # The next tries, soonest first; "again" when the email was tried before.
        "next": [{"at": m["next"], "again": was_tried(m)} for m in coming[:5]],
        "latest": [{"at": int(at), "kind": kind or "other", "host": host} for at, kind, host in tries[:-9:-1]],
        "hours": by_hour(tries, now),
        "sent": {
            "ten_minutes": sum(at >= now - 600 for at in sent),
            "hour": sum(at >= now - 3600 for at in sent),
            "today": sum(at >= midnight for at in sent),
        },
        "queue": {
            "total": len(messages),
            "again": sum(was_tried(m) for m in messages),
            "change_hour": len(messages) - hour_ago[-1][1] if hour_ago else None,
            "by_domain": by_domain,
            "messages": messages[:MAX_MESSAGES],
        },
    }


def main():
    os.makedirs(STATE_DIR, mode=0o700, exist_ok=True)
    lock = open(STATE_DIR + "/lock", "w")
    started = time.monotonic()
    while True:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            break
        except OSError:
            # The run before is about to end; after a slow round that takes a little longer.
            if time.monotonic() - started > 30:
                return 0
            time.sleep(0.5)

    state, log = load_state(), Log()
    while True:
        seen = ask_mark()
        try:
            status = round_trip(state, time.time(), log)
        finally:
            save_state(state)
        publish(status)
        if "--once" in sys.argv:
            return 0

        # Until the next round, but at once when a button is pressed.
        until = min(time.monotonic() + ROUND_SECONDS, started + RUN_SECONDS)
        while ask_mark() == seen and time.monotonic() < until:
            time.sleep(0.5)
        if ask_mark() == seen and time.monotonic() >= started + RUN_SECONDS:
            return 0


if __name__ == "__main__":
    sys.exit(main())
