<?php

namespace Tests\Feature\Mail;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Mail\MailLogImporter;
use App\Services\Mail\PostfixLogParser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase 4: real delivery results from the Postfix log into email_logs.
 */
class MailLogImportTest extends TestCase
{
    use RefreshDatabase;

    private const OUTGOING = <<<'LOG'
2026-12-17T10:00:01.100000+00:00 srv1 postfix/submission/smtpd[1001]: 4YAbCd1234z: client=unknown[203.0.113.50], sasl_method=PLAIN, sasl_username=Usman@hunario.com
2026-12-17T10:00:01.200000+00:00 srv1 postfix/cleanup[1002]: 4YAbCd1234z: message-id=<abc123@hunario.com>
2026-12-17T10:00:01.210000+00:00 srv1 postfix/cleanup[1002]: 4YAbCd1234z: info: header Subject: =?UTF-8?B?U2FsYW0gQWxp?= from unknown[203.0.113.50]; from=<usman@hunario.com> to=<ali@gmail.com> proto=ESMTP helo=<[192.168.1.5]>
2026-12-17T10:00:01.300000+00:00 srv1 postfix/qmgr[900]: 4YAbCd1234z: from=<usman@hunario.com>, size=1520, nrcpt=3 (queue active)
2026-12-17T10:00:02.400000+00:00 srv1 postfix/smtp[1003]: 4YAbCd1234z: to=<ali@gmail.com>, relay=gmail-smtp-in.l.google.com[142.250.1.26]:25, delay=1.3, delays=0.2/0.01/0.5/0.6, dsn=2.0.0, status=sent (250 2.0.0 OK  1734429602 a1si123 - gsmtp)
2026-12-17T10:00:02.500000+00:00 srv1 postfix/smtp[1004]: 4YAbCd1234z: to=<bad@nowhere.example>, relay=none, delay=1.4, delays=1.4/0/0/0, dsn=5.4.4, status=bounced (Host or domain name not found. Name service error for name=nowhere.example type=A: Host not found)
2026-12-17T10:00:02.600000+00:00 srv1 postfix/lmtp[1005]: 4YAbCd1234z: to=<info@hunario.com>, relay=mail.hunario.com[private/dovecot-lmtp], delay=0.2, delays=0.1/0/0/0.1, dsn=2.0.0, status=sent (250 2.0.0 <info@hunario.com> kD2wFmAhYWf0BwAAtFxfJQ Saved)

LOG;

    private const INCOMING = <<<'LOG'
2026-12-17T11:00:00.000000+00:00 srv1 postfix/smtpd[2001]: 4YIncoming01: client=mail-wr1-f41.google.com[209.85.221.41]
2026-12-17T11:00:00.100000+00:00 srv1 postfix/cleanup[2002]: 4YIncoming01: message-id=<CAF+xyz@mail.gmail.com>
2026-12-17T11:00:00.110000+00:00 srv1 postfix/cleanup[2002]: 4YIncoming01: info: header Subject: Re: Project from mail-wr1-f41.google.com[209.85.221.41]; from=<ali@gmail.com> to=<usman@hunario.com> proto=ESMTP helo=<mail-wr1-f41.google.com>
2026-12-17T11:00:00.200000+00:00 srv1 postfix/qmgr[900]: 4YIncoming01: from=<ali@gmail.com>, size=4000, nrcpt=1 (queue active)
2026-12-17T11:00:00.300000+00:00 srv1 postfix/lmtp[2003]: 4YIncoming01: to=<usman@hunario.com>, relay=mail.hunario.com[private/dovecot-lmtp], delay=0.3, delays=0.2/0.01/0.01/0.08, dsn=2.0.0, status=sent (250 2.0.0 <usman@hunario.com> kD2wFmAhYWf0BwAAtFxfJQ Saved)

LOG;

    private EmailAccount $usman;

    private EmailAccount $info;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $domain = Domain::factory()->create(['name' => 'hunario.com']);
        $this->usman = EmailAccount::factory()->for($user)->for($domain)->create(['local_part' => 'usman', 'email' => 'usman@hunario.com']);
        $this->info = EmailAccount::factory()->for($user)->for($domain)->create(['local_part' => 'info', 'email' => 'info@hunario.com']);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function logFile(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'maillog');
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }

    public function test_parser_reads_both_syslog_formats(): void
    {
        $parser = new PostfixLogParser;
        $now = CarbonImmutable::parse('2026-12-17 12:00:00');

        $event = $parser->parse('Dec 17 10:00:02 srv1 postfix/smtp[1003]: 4YAbCd1234z: to=<Ali@Gmail.com>, relay=x[1.2.3.4]:25, conn_use=2, delay=1, delays=0/0/0/1, dsn=2.0.0, status=sent (250 OK)', $now);
        $this->assertSame('delivery', $event['type']);
        $this->assertSame('ali@gmail.com', $event['to']);
        $this->assertSame('sent', $event['status']);
        $this->assertSame('250 OK', $event['response']);
        $this->assertFalse($event['local']);
        $this->assertSame('2026-12-17 10:00:02', $event['time']->format('Y-m-d H:i:s'));

        // A December line read in January belongs to last year.
        $old = $parser->parse('Dec 31 23:59:00 srv1 postfix/qmgr[1]: 4YAbCd1234z: from=<a@b.c>, size=1, nrcpt=1 (queue active)', CarbonImmutable::parse('2027-01-01 00:01:00'));
        $this->assertSame(2026, $old['time']->year);

        $this->assertNull($parser->parse('2026-12-17T10:00:00+00:00 srv1 postfix/smtpd[1]: connect from unknown[1.2.3.4]'));
        $this->assertNull($parser->parse('2026-12-17T10:00:00+00:00 srv1 postfix/smtpd[1]: NOQUEUE: reject: RCPT from x[1.2.3.4]: 550 5.1.1 User unknown; from=<a@b> to=<c@d>'));
        $this->assertNull($parser->parse('2026-12-17T10:00:00+00:00 srv1 dovecot: imap-login: Login: user=<usman@hunario.com>'));
    }

    public function test_outgoing_mail_is_recorded_per_recipient_with_the_real_answer(): void
    {
        $stats = app(MailLogImporter::class)->import($this->logFile(self::OUTGOING));

        $this->assertSame(7, $stats['lines']);
        $this->assertSame(4, $stats['logs']);

        $sent = EmailLog::where('direction', 'out')->where('to_email', 'ali@gmail.com')->firstOrFail();
        $this->assertSame($this->usman->id, $sent->email_account_id);
        $this->assertSame('sent', $sent->status);
        $this->assertSame('Salam Ali', $sent->subject);
        $this->assertSame('abc123@hunario.com', $sent->message_id);
        $this->assertSame('usman@hunario.com', $sent->from_email);
        $this->assertSame('4YAbCd1234z', $sent->queue_id);
        $this->assertStringContainsString('250 2.0.0 OK', $sent->smtp_response);
        $this->assertSame('2026-12-17 10:00:02', $sent->created_at->format('Y-m-d H:i:s'));

        $bounced = EmailLog::where('to_email', 'bad@nowhere.example')->firstOrFail();
        $this->assertSame('bounced', $bounced->status);
        $this->assertStringContainsString('Host not found', $bounced->smtp_response);

        // Mail between two of our mailboxes: sent by usman, received by info.
        $this->assertSame('sent', EmailLog::where('direction', 'out')->where('to_email', 'info@hunario.com')->value('status'));
        $received = EmailLog::where('direction', 'in')->firstOrFail();
        $this->assertSame($this->info->id, $received->email_account_id);
        $this->assertSame('received', $received->status);
    }

    public function test_incoming_mail_is_recorded_for_the_mailbox(): void
    {
        app(MailLogImporter::class)->import($this->logFile(self::INCOMING));

        $log = EmailLog::sole();
        $this->assertSame('in', $log->direction);
        $this->assertSame($this->usman->id, $log->email_account_id);
        $this->assertSame('ali@gmail.com', $log->from_email);
        $this->assertSame('Re: Project', $log->subject);
        $this->assertSame('received', $log->status);
    }

    public function test_a_forged_sender_address_is_not_counted_as_sent_by_our_mailbox(): void
    {
        app(MailLogImporter::class)->import($this->logFile(<<<'LOG'
2026-12-17T11:00:00.000000+00:00 srv1 postfix/smtpd[1]: 4YForged0001: client=bad.example[198.51.100.66]
2026-12-17T11:00:00.200000+00:00 srv1 postfix/qmgr[2]: 4YForged0001: from=<usman@hunario.com>, size=900, nrcpt=1 (queue active)
2026-12-17T11:00:00.300000+00:00 srv1 postfix/lmtp[3]: 4YForged0001: to=<info@hunario.com>, relay=mail.hunario.com[private/dovecot-lmtp], delay=0.1, delays=0/0/0/0.1, dsn=2.0.0, status=sent (250 2.0.0 Saved)

LOG));

        $this->assertSame(0, EmailLog::where('direction', 'out')->count());
        $this->assertSame(1, EmailLog::where('direction', 'in')->count());
    }

    public function test_deferred_mail_is_queued_then_updated(): void
    {
        $file = $this->logFile(<<<'LOG'
2026-12-17T10:00:00.000000+00:00 srv1 postfix/submission/smtpd[1]: 4YDefer00001: client=x[203.0.113.50], sasl_method=LOGIN, sasl_username=usman@hunario.com
2026-12-17T10:00:30.000000+00:00 srv1 postfix/smtp[2]: 4YDefer00001: to=<x@slow.example>, relay=none, delay=30, delays=0.1/0/30/0, dsn=4.4.1, status=deferred (connect to mx.slow.example[198.51.100.9]:25: Connection timed out)

LOG);
        $importer = app(MailLogImporter::class);
        $importer->import($file);
        $this->assertSame('queued', EmailLog::sole()->status);

        file_put_contents($file, "2026-12-17T10:10:00.000000+00:00 srv1 postfix/smtp[3]: 4YDefer00001: to=<x@slow.example>, relay=mx.slow.example[198.51.100.9]:25, delay=600, delays=570/0/10/20, dsn=2.0.0, status=sent (250 Queued)\n", FILE_APPEND);
        app(MailLogImporter::class)->import($file);

        $log = EmailLog::sole();
        $this->assertSame('sent', $log->status);
        $this->assertSame('250 Queued', $log->smtp_response);
        $this->assertSame('2026-12-17 10:00:30', $log->created_at->format('Y-m-d H:i:s'));
    }

    public function test_expired_and_refused_mail(): void
    {
        app(MailLogImporter::class)->import($this->logFile(<<<'LOG'
2026-12-17T10:00:00.000000+00:00 srv1 postfix/submission/smtpd[1]: 4YExpire0001: client=x[203.0.113.50], sasl_method=PLAIN, sasl_username=usman@hunario.com
2026-12-17T10:00:30.000000+00:00 srv1 postfix/smtp[2]: 4YExpire0001: to=<x@dead.example>, relay=none, delay=30, delays=0/0/30/0, dsn=4.4.1, status=deferred (connect to mx.dead.example[198.51.100.9]:25: Connection refused)
2026-12-22T10:00:00.000000+00:00 srv1 postfix/qmgr[3]: 4YExpire0001: from=<usman@hunario.com>, status=expired, returned to sender
2026-12-17T12:00:00.000000+00:00 srv1 postfix/submission/smtpd[4]: 4YReject0001: client=x[203.0.113.50], sasl_method=PLAIN, sasl_username=usman@hunario.com
2026-12-17T12:00:01.000000+00:00 srv1 postfix/submission/smtpd[4]: 4YReject0001: reject: END-OF-MESSAGE from x[203.0.113.50]: 550 5.7.1 <END-OF-MESSAGE>: End-of-data rejected: Daily sending limit of 5 emails reached. Sending is possible again tomorrow.; from=<usman@hunario.com> to=<ali@gmail.com> proto=ESMTP helo=<pc>

LOG));

        $this->assertSame('bounced', EmailLog::where('to_email', 'x@dead.example')->value('status'));

        $refused = EmailLog::where('queue_id', '4YReject0001')->sole();
        $this->assertSame('failed', $refused->status);
        $this->assertSame('ali@gmail.com', $refused->to_email);
        $this->assertStringContainsString('Daily sending limit of 5 emails reached', $refused->smtp_response);
    }

    public function test_reading_continues_where_it_stopped_and_never_duplicates(): void
    {
        $file = $this->logFile(self::OUTGOING);
        app(MailLogImporter::class)->import($file);
        $this->assertSame(4, EmailLog::count());

        // Nothing new: nothing read.
        $this->assertSame(0, app(MailLogImporter::class)->import($file)['lines']);

        // Lost position (e.g. cache cleared): the same lines are read again without duplicates.
        Cache::forget(MailLogImporter::CURSOR_KEY);
        app(MailLogImporter::class)->import($file);
        $this->assertSame(4, EmailLog::count());

        // A half-written last line waits for the next run.
        file_put_contents($file, '2026-12-17T11:00:00.000000+00:00 srv1 postfix/smtpd[2001]: 4YIncom', FILE_APPEND);
        $this->assertSame(0, app(MailLogImporter::class)->import($file)['lines']);
    }

    public function test_rotated_log_is_finished_before_the_new_one(): void
    {
        $file = $this->logFile(substr(self::OUTGOING, 0, strpos(self::OUTGOING, "\n") + 1));
        $inodes = [$file => 1];

        $importer = new class(new PostfixLogParser, $inodes) extends MailLogImporter
        {
            public function __construct(PostfixLogParser $parser, public array $inodes)
            {
                parent::__construct($parser);
            }

            protected function inode(string $file): int
            {
                return $this->inodes[$file] ?? 0;
            }
        };

        $importer->import($file); // only the login line so far

        // logrotate: the old file (with the rest of the lines) becomes file.1, a new file starts.
        file_put_contents($file, substr(self::OUTGOING, strpos(self::OUTGOING, "\n") + 1), FILE_APPEND);
        rename($file, $file.'.1');
        $this->files[] = $file.'.1';
        file_put_contents($file, self::INCOMING);
        $importer->inodes = [$file.'.1' => 1, $file => 2];

        $importer->import($file);

        // The rest of the old file (3 sent + 1 received) and the new file (1 received).
        $this->assertSame(3, EmailLog::where('direction', 'out')->count());
        $this->assertSame(2, EmailLog::where('direction', 'in')->count());
    }

    public function test_command_records_its_run_and_reports_an_unreadable_log(): void
    {
        config(['mailserver.log_file' => null]);
        $this->artisan('mail:import-log')->expectsOutputToContain('MAIL_LOG_FILE is not set')->assertSuccessful();

        config(['mailserver.log_file' => sys_get_temp_dir().'/does-not-exist-'.uniqid().'.log']);
        $this->artisan('mail:import-log')->assertFailed();
        $this->assertStringContainsString('cannot be read', Cache::get(MailLogImporter::LAST_RUN_KEY)['error']);

        config(['mailserver.log_file' => $this->logFile(self::INCOMING)]);
        $this->artisan('mail:import-log')->expectsOutputToContain('1 email log rows written')->assertSuccessful();
        $this->assertNull(Cache::get(MailLogImporter::LAST_RUN_KEY)['error']);
    }
}
