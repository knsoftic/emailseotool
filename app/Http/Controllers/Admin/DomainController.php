<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Services\Dkim\DkimKeyGenerator;
use App\Services\Dns\DomainDnsChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin panel: mail domains, their DNS records and DNS checks.
 */
class DomainController extends Controller
{
    /** Letters, digits and hyphens per label, at least one dot, e.g. mail.hunario.com */
    public const HOSTNAME_REGEX = '/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        $domains = Domain::query()
            ->withCount('emailAccounts')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.domains.index', compact('domains', 'search'));
    }

    public function create(): View
    {
        return view('admin.domains.create', ['domain' => new Domain(['is_active' => true])]);
    }

    public function store(Request $request, DkimKeyGenerator $dkim): RedirectResponse
    {
        $request->merge([
            'name' => Str::lower(trim((string) $request->input('name'))),
            'mail_host' => Str::lower(trim((string) $request->input('mail_host'))) ?: null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:253', 'regex:'.self::HOSTNAME_REGEX, 'unique:domains,name'],
            'mail_host' => ['nullable', 'string', 'max:253', 'regex:'.self::HOSTNAME_REGEX],
            'is_active' => ['boolean'],
        ], [
            'name.regex' => 'Enter a domain name like example.com (without http:// or www).',
            'mail_host.regex' => 'Enter a host name like mail.example.com.',
        ]);

        $keys = $dkim->generate();

        $domain = Domain::create([
            'name' => $data['name'],
            'mail_host' => $data['mail_host'] ?? (config('mailserver.hostname') ?: "mail.{$data['name']}"),
            'is_active' => $request->boolean('is_active'),
            'dkim_selector' => config('mailserver.dkim_selector', 'mail'),
            'dkim_public_key' => $keys['public'],
            'dkim_private_key' => $keys['private'],
        ]);

        return redirect()->route('admin.domains.show', $domain)
            ->with('success', "Domain {$domain->name} added. Add the DNS records below at your domain provider, then click \"Check DNS\".");
    }

    public function show(Domain $domain): View
    {
        $domain->load(['emailAccounts' => fn ($query) => $query->with('user')->orderBy('email')]);

        return view('admin.domains.show', [
            'domain' => $domain,
            'records' => $domain->requiredDnsRecords(),
            'report' => $domain->dns_report ?? [],
        ]);
    }

    public function edit(Domain $domain): View
    {
        return view('admin.domains.edit', compact('domain'));
    }

    public function update(Request $request, Domain $domain): RedirectResponse
    {
        $request->merge(['mail_host' => Str::lower(trim((string) $request->input('mail_host')))]);

        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:253', 'regex:'.self::HOSTNAME_REGEX],
            'is_active' => ['boolean'],
        ], [
            'mail_host.regex' => 'Enter a host name like mail.example.com.',
        ]);

        $domain->fill([
            'mail_host' => $data['mail_host'],
            'is_active' => $request->boolean('is_active'),
        ]);

        // A new mail host means the old DNS results no longer apply.
        if ($domain->isDirty('mail_host')) {
            $domain->forceFill([
                'mx_ok' => null, 'spf_ok' => null, 'dkim_ok' => null, 'dmarc_ok' => null, 'ssl_ok' => null,
                'dns_report' => null, 'last_checked_at' => null,
            ]);
        }

        $domain->save();

        return redirect()->route('admin.domains.show', $domain)->with('success', 'Domain updated.');
    }

    public function destroy(Domain $domain): RedirectResponse
    {
        $count = $domain->emailAccounts()->count();

        if ($count > 0) {
            return back()->with('error', "{$domain->name} still has {$count} mailbox(es). Delete them first.");
        }

        $domain->delete();

        return redirect()->route('admin.domains.index')->with('success', "Domain {$domain->name} deleted.");
    }

    public function check(Domain $domain, DomainDnsChecker $checker): RedirectResponse
    {
        $checker->check($domain);

        $passed = $domain->passedChecks();
        $total = count(Domain::CHECKS);

        return redirect()->route('admin.domains.show', $domain)
            ->with($passed === $total ? 'success' : 'error', "DNS checked: {$passed} of {$total} checks passed.");
    }
}
