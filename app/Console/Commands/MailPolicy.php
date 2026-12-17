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
        // Nothing but policy answers may reach Postfix on stdout.
        ini_set('display_errors', 'stderr');

        $server->run(STDIN, STDOUT);

        return self::SUCCESS;
    }
}
