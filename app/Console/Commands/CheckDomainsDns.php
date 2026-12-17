<?php

namespace App\Console\Commands;

use App\Models\Domain;
use App\Services\Dns\DomainDnsChecker;
use Illuminate\Console\Command;

/**
 * Re-checks the DNS of every active domain (runs daily from the scheduler).
 */
class CheckDomainsDns extends Command
{
    protected $signature = 'domains:check-dns {domain? : Only this domain name}';

    protected $description = 'Check MX, SPF, DKIM, DMARC and SSL of the mail domains';

    public function handle(DomainDnsChecker $checker): int
    {
        $domains = Domain::query()
            ->when($this->argument('domain'), fn ($query, $name) => $query->where('name', $name))
            ->unless($this->argument('domain'), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->get();

        if ($domains->isEmpty()) {
            $this->warn('No domains to check.');

            return self::SUCCESS;
        }

        foreach ($domains as $domain) {
            $checker->check($domain);

            $this->line(sprintf(
                '%-30s %d/%d passed  %s',
                $domain->name,
                $domain->passedChecks(),
                count(Domain::CHECKS),
                collect(Domain::CHECKS)->map(fn ($label, $key) => $label.':'.($domain->{$key.'_ok'} ? 'ok' : 'no'))->implode(' '),
            ));
        }

        return self::SUCCESS;
    }
}
