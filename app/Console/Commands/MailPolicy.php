<?php

namespace App\Console\Commands;

use App\Services\Mail\PolicyServer;
use Illuminate\Console\Command;

/**
 * Postfix starts this itself (master.cf "spawn" service) and talks to it over
 * stdin / stdout. Not meant to be run by hand.
 */
class MailPolicy extends Command
{
    protected $signature = 'mail:policy';

    protected $description = 'Postfix policy service that enforces daily sending limits (started by Postfix)';

    public function handle(PolicyServer $server): int
    {
        // Postfix's spawn service connects stdout AND stderr to its socket, so a
        // PHP message on either one would break the answer ("Server configuration
        // problem"). PHP's own messages go to a log file instead.
        ini_set('display_errors', '0');
        ini_set('error_log', storage_path('logs/mail-policy.log'));

        $server->run(STDIN, STDOUT);

        return self::SUCCESS;
    }
}
