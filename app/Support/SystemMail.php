<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as Notifications;
use Throwable;

/**
 * Sends the system's emails to users (App\Notifications). A mail server
 * problem never breaks the page or command that sends: it is logged and
 * reported as false.
 */
class SystemMail
{
    /** Send to a user, or to an address (e.g. the old login email). */
    public static function send(User|string $to, Notification $notification): bool
    {
        try {
            if (is_string($to)) {
                Notifications::route('mail', $to)->notifyNow($notification);
            } else {
                $to->notifyNow($notification);
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('System email not sent: '.class_basename($notification).' to '.(is_string($to) ? $to : $to->email).': '.$e->getMessage());

            return false;
        }
    }

    /**
     * Sends at most once per user and key (e.g. "plan-ending:2027-01-21").
     * The key is only kept when the email went out, so a failed one is tried
     * again next time.
     *
     * @param  Closure(): Notification  $make
     */
    public static function once(User $user, string $key, Closure $make): bool
    {
        if (DB::table('sent_notifications')->where('user_id', $user->id)->where('key', $key)->exists()) {
            return false;
        }

        if (! self::send($user, $make())) {
            return false;
        }

        DB::table('sent_notifications')->insertOrIgnore(['user_id' => $user->id, 'key' => $key, 'created_at' => now()]);

        return true;
    }

    /**
     * Text from outside (an email subject, a sender name) made safe for the
     * Markdown of a notification email: it cannot become a link or a heading.
     */
    public static function plain(?string $text, int $max = 120): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text) ?? '');
        $text = mb_strimwidth($text, 0, $max, '…');

        return preg_replace('/([\\\\`*_{}\[\]()<>#+\-.!|~])/', '\\\\$1', $text) ?? '';
    }
}
