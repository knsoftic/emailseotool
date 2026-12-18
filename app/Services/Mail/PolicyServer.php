<?php

namespace App\Services\Mail;

use Throwable;

/**
 * Postfix policy service (SMTPD_POLICY_README): Postfix writes "name=value" lines
 * ending with an empty line, and expects "action=..." plus an empty line back.
 *
 * Asked at END-OF-MESSAGE for mail from logged-in mailboxes (ports 587/465), when
 * the number of recipients is known. Answers:
 *  - DUNNO: let Postfix carry on (allowed, or not our business);
 *  - 550:   refuse, daily limit reached (the mail app shows the reason);
 *  - 451:   temporary problem, the mail app tries again later.
 */
class PolicyServer
{
    private const RETRY = '451 4.3.0 Could not check the sending limit. Please try again in a few minutes.';

    public function __construct(private readonly SendLimiter $limiter) {}

    /**
     * Answers requests until Postfix closes the connection.
     *
     * @param  resource  $in
     * @param  resource  $out
     */
    public function run($in, $out): int
    {
        $attributes = [];
        $handled = 0;

        while (($line = fgets($in)) !== false) {
            $line = rtrim($line, "\r\n");

            if ($line !== '') {
                [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
                $attributes[$name] = $value;

                continue;
            }

            try {
                $action = $this->decide($attributes);
            } catch (Throwable) {
                $action = self::RETRY;
            }

            fwrite($out, 'action='.$action."\n\n");
            fflush($out);
            $attributes = [];
            $handled++;
        }

        return $handled;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    public function decide(array $attributes): string
    {
        $login = trim($attributes['sasl_username'] ?? '');

        if (($attributes['request'] ?? '') !== 'smtpd_access_policy'
            || $login === ''
            || ($attributes['protocol_state'] ?? '') !== 'END-OF-MESSAGE') {
            return 'DUNNO';
        }

        try {
            $result = $this->limiter->attempt($login, (int) ($attributes['recipient_count'] ?? 1));
        } catch (Throwable $e) {
            // Even when the error cannot be logged, Postfix must get an answer.
            rescue(fn () => report($e), report: false);

            return self::RETRY;
        }

        return $result['allowed'] ? 'DUNNO' : '550 5.7.1 '.$result['message'];
    }
}
