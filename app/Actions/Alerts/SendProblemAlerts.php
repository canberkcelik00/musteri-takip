<?php

namespace App\Actions\Alerts;

use App\Enums\AlertKind;
use App\Enums\CustomerServiceStatus;
use App\Mail\ProblemAlertMail;
use App\Models\AccountUsage;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\SentAlert;
use App\Models\Server;
use App\Models\ServerUsage;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail the problems that stay until someone fixes them (U-45), everything new in one e-mail:
 * hosting domains that no longer point to their server, servers that cannot be read, and customer
 * services whose renewal could not be processed. Called on every scheduler run.
 *
 * A problem is announced once. When it is gone its mark is removed, so a later return is news
 * again. A failed send records nothing, so the next run tries again.
 */
class SendProblemAlerts
{
    /**
     * A server counts as unreadable once its reads have been failing this long, so one stray
     * timeout says nothing.
     */
    public const int SERVER_FAILING_HOURS = 3;

    /**
     * These problems carry no date of their own, so their marks share one.
     */
    private const string NO_DATE = '2000-01-01';

    public function __construct(
        private readonly Settings $settings,
        private readonly SentAlerts $sentAlerts,
    ) {}

    /**
     * @return int the number of problems e-mailed
     */
    public function handle(): int
    {
        $recipients = $this->settings->notificationEmails();

        if ($recipients === []) {
            return 0;
        }

        $now = Carbon::now(config('app.timezone'))->startOfSecond();
        $date = fn (): CarbonInterface => Carbon::parse(self::NO_DATE, config('app.timezone'));

        $moved = $this->movedDomains();
        $servers = $this->unreadableServers($now);
        $services = $this->failedRenewals();

        $this->forgetSolved(AlertKind::DomainMoved, $moved->pluck('id'));
        $this->forgetSolved(AlertKind::ServerUnreachable, $servers->pluck('id'));
        $this->forgetSolved(AlertKind::RenewalFailed, $services->pluck('id'));

        $moved = $this->sentAlerts->unsent(AlertKind::DomainMoved, $moved, $date);
        $servers = $this->sentAlerts->unsent(AlertKind::ServerUnreachable, $servers, $date);
        $services = $this->sentAlerts->unsent(AlertKind::RenewalFailed, $services, $date);

        $count = $moved->count() + $servers->count() + $services->count();

        if ($count === 0) {
            return 0;
        }

        Mail::to($recipients)->send(new ProblemAlertMail($moved, $servers, $services));

        $this->sentAlerts->record(AlertKind::DomainMoved, $moved, $date, $now);
        $this->sentAlerts->record(AlertKind::ServerUnreachable, $servers, $date, $now);
        $this->sentAlerts->record(AlertKind::RenewalFailed, $services, $date, $now);

        return $count;
    }

    /**
     * @param  Collection<int, mixed>  $current  ids of the records that still have the problem
     */
    private function forgetSolved(AlertKind $kind, Collection $current): void
    {
        SentAlert::query()->where('kind', $kind)->whereNotIn('subject_id', $current->all())->delete();
    }

    /**
     * @return Collection<int, CustomerServiceItem>
     */
    private function movedDomains(): Collection
    {
        return CustomerServiceItem::query()
            ->where('points_to_server', false)
            ->whereHas('customerService', fn (Builder $services): Builder => $services
                ->where('status', CustomerServiceStatus::Active)
                ->whereHas('customer', fn (Builder $customers): Builder => $customers->scopes(['notArchived'])))
            ->with('customerService.customer')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * Servers whose latest read failed, with no successful one for
     * {@see self::SERVER_FAILING_HOURS} hours. The reseller totals speak for a WHM server; a
     * cPanel server has none, so its most recently tried account does. Older rows of accounts no
     * longer refreshed are not asked. `last_read_at` holds the last successful read.
     *
     * @return Collection<int, Server>
     */
    private function unreadableServers(Carbon $now): Collection
    {
        $totals = ServerUsage::query()->get()->keyBy('server_id');
        $accounts = AccountUsage::query()->get()->groupBy('server_id');
        $since = $now->copy()->subHours(self::SERVER_FAILING_HOURS);

        return Server::query()
            ->orderBy('name')
            ->get()
            ->toBase()
            ->filter(function (Server $server) use ($totals, $accounts, $since): bool {
                $latest = $totals->get($server->id) ?? $accounts->get($server->id)
                    ?->sortByDesc(fn (AccountUsage $usage): ?Carbon => $usage->failed_at ?? $usage->refreshed_at)
                    ->first();

                $server->setAttribute('last_read_at', $latest?->refreshed_at);

                return $latest?->failed_at !== null
                    && ($latest->refreshed_at === null || $latest->refreshed_at->lte($since));
            })
            ->values();
    }

    /**
     * The customer services that failed in the last scheduler run: their renewal charge or new
     * period may be missing.
     *
     * @return Collection<int, CustomerService>
     */
    private function failedRenewals(): Collection
    {
        return CustomerService::query()
            ->with('customer')
            ->whereKey($this->settings->schedulerFailedServiceIds())
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
