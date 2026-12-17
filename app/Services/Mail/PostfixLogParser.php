<?php

namespace App\Services\Mail;

use Carbon\CarbonImmutable;

/**
 * Turns one Postfix log line into an event the importer understands, or null for
 * lines that do not matter (connections, warnings, NOQUEUE rejects, ...).
 *
 * Accepts the rsyslog file format ("2026-12-17T14:05:01.123456+00:00 host postfix/smtp[12]: ...")
 * and the classic syslog format ("Dec 17 14:05:01 host postfix/smtp[12]: ...").
 *
 * Event types: auth, message-id, subject, from, delivery, expired, reject.
 */
class PostfixLogParser
{
    private const LINE = '/^(?<ts>\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?|[A-Z][a-z]{2}\s+\d{1,2}\s\d{2}:\d{2}:\d{2})\s+\S+\s+(?<prog>postfix[\w\/.-]*)\[\d+\]:\s(?<msg>.*)$/';

    // Queue ID (short hex or long format); "NOQUEUE: reject" lines have none and are skipped.
    private const QUEUED = '/^(?!NOQUEUE:)(?<qid>[0-9A-Za-z]{6,20}):\s(?<rest>.*)$/';

    /**
     * @return array<string, mixed>|null
     */
    public function parse(string $line, ?CarbonImmutable $now = null): ?array
    {
        $line = rtrim($line, "\r\n");

        if (! preg_match(self::LINE, $line, $m) || ! preg_match(self::QUEUED, $m['msg'], $q)) {
            return null;
        }

        // "postfix/submission/smtpd" -> "smtpd"
        $parts = explode('/', $m['prog']);
        $service = end($parts);
        $rest = $q['rest'];
        $event = [
            'time' => $this->time($m['ts'], $now ?? CarbonImmutable::now()),
            'service' => $service,
            'queue_id' => $q['qid'],
        ];

        // postfix/submission/smtpd: 4Yx: client=host[1.2.3.4], sasl_method=PLAIN, sasl_username=usman@hunario.com
        if (preg_match('/(?:^|,\s)sasl_username=([^,\s]+)/', $rest, $x)) {
            return $event + ['type' => 'auth', 'sasl_username' => strtolower($x[1])];
        }

        // postfix/cleanup: 4Yx: message-id=<abc@hunario.com>
        if ($service === 'cleanup' && preg_match('/^message-id=<?([^<>\s]*)>?/', $rest, $x)) {
            return $event + ['type' => 'message-id', 'message_id' => $x[1]];
        }

        // postfix/cleanup: 4Yx: info: header Subject: Hello from host[1.2.3.4]; from=<a@b> to=<c@d> ...
        // (logged by the header_checks rule the install script adds)
        if (preg_match('/^info: header Subject: (.*) from (?:local|\S+\[[^\]]*\]); from=</', $rest, $x)) {
            return $event + ['type' => 'subject', 'subject' => $this->decodeSubject($x[1])];
        }

        // postfix/qmgr: 4Yx: from=<usman@hunario.com>, size=1234, nrcpt=1 (queue active)
        // postfix/qmgr: 4Yx: from=<usman@hunario.com>, status=expired, returned to sender
        if ($service === 'qmgr' && preg_match('/^from=<([^>]*)>, (size=|status=expired)/', $rest, $x)) {
            return $event + [
                'type' => $x[2] === 'size=' ? 'from' : 'expired',
                'from' => strtolower($x[1]),
            ];
        }

        // postfix/smtp: 4Yx: to=<ali@gmail.com>, relay=gmail-smtp-in...[1.2.3.4]:25, delay=1.2, ..., dsn=2.0.0, status=sent (250 2.0.0 OK ...)
        // postfix/lmtp: 4Yx: to=<usman@hunario.com>, relay=mail.hunario.com[private/dovecot-lmtp], ..., status=sent (250 2.0.0 ... Saved)
        if (preg_match('/^to=<([^>]*)>,(?: orig_to=<[^>]*>,)? relay=([^,]+),.*?dsn=(\d\.\d{1,3}\.\d{1,3}), status=(\w+)(?: \((.*)\))?$/', $rest, $x)) {
            return $event + [
                'type' => 'delivery',
                'to' => strtolower($x[1]),
                'relay' => $x[2],
                'dsn' => $x[3],
                'status' => $x[4],
                'response' => $x[5] ?? null,
                'local' => $service === 'lmtp' || str_contains($x[2], 'dovecot-lmtp'),
            ];
        }

        // postfix/submission/smtpd: 4Yx: reject: END-OF-MESSAGE from host[1.2.3.4]: 550 5.7.1 ...; from=<a@b> to=<c@d> proto=ESMTP ...
        // postfix/cleanup: 4Yx: milter-reject: END-OF-MESSAGE from host[1.2.3.4]: 5.7.1 Spam message rejected; from=<a@b> to=<c@d> ...
        if (preg_match('/^(?:milter-)?reject: \S+ from \S+\[[^\]]*\]: (.*?); from=<([^>]*)> to=<([^>]*)>/', $rest, $x)) {
            return $event + [
                'type' => 'reject',
                'response' => $x[1],
                'from' => strtolower($x[2]),
                'to' => strtolower($x[3]),
            ];
        }

        return null;
    }

    private function time(string $stamp, CarbonImmutable $now): CarbonImmutable
    {
        $zone = config('app.timezone');

        if (str_contains($stamp, 'T')) {
            return CarbonImmutable::parse($stamp)->setTimezone($zone);
        }

        // Classic syslog has no year: use this year, or last year for a date in the future.
        $time = CarbonImmutable::createFromFormat('Y M j H:i:s', $now->year.' '.preg_replace('/\s+/', ' ', $stamp), $zone);

        return $time->greaterThan($now->addDay()) ? $time->subYear() : $time;
    }

    private function decodeSubject(string $subject): string
    {
        $decoded = function_exists('iconv_mime_decode')
            ? @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')
            : false;

        $subject = trim($decoded !== false ? $decoded : $subject);

        return mb_strimwidth($subject, 0, 250, '…', 'UTF-8');
    }
}
