<?php

namespace App\Actions\Alerts;

use App\Enums\AlertKind;
use App\Enums\CustomerServiceStatus;
use App\Mail\SiteAlertMail;
use App\Models\SentAlert;
use App\Models\SiteIncident;
use App\Support\Dns\HostName;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail the sites that went down and the ones that answer again (U-45), everything new in one
 * e-mail. Called on every scheduler run, after the site probe.
 *
 * "Answers again" goes only for an outage that was announced, and only while the site is still
 * watched: an incident that ended because the service was cancelled, the customer archived or the
 * domain changed is not a recovery. A failed send records nothing, so the next run tries again.
 */
class SendSiteAlerts
{
    /**
     * A recovery older than this is no longer news.
     */
    private const RECOVERY_HOURS = 24;

    public function __construct(
        private readonly Settings $settings,
        private readonly SentAlerts $sentAlerts,
    ) {}

    /**
     * @return int the number of outages and recoveries e-mailed
     */
    public function handle(): int
    {
        $recipients = $this->settings->notificationEmails();

        if ($recipients === []) {
            return 0;
        }

        $now = Carbon::now(config('app.timezone'))->startOfSecond();
        $startedOn = fn (SiteIncident $incident): CarbonInterface => $incident->started_at;

        $down = $this->sentAlerts->unsent(AlertKind::SiteDown, $this->watched()->open()->get()->toBase(), $startedOn);

        $recovered = $this->watched()
            ->where('ended_at', '>=', $now->copy()->subHours(self::RECOVERY_HOURS))
            ->whereIn('id', SentAlert::query()->select('subject_id')->where('kind', AlertKind::SiteDown))
            ->get()
            ->filter(fn (SiteIncident $incident): bool => HostName::normalize((string) ($incident->item->details['domain'] ?? '')) === $incident->domain)
            ->values()
            ->toBase();
        $recovered = $this->sentAlerts->unsent(AlertKind::SiteUp, $recovered, $startedOn);

        if ($down->isEmpty() && $recovered->isEmpty()) {
            return 0;
        }

        Mail::to($recipients)->send(new SiteAlertMail($down, $recovered));

        $this->sentAlerts->record(AlertKind::SiteDown, $down, $startedOn, $now);
        $this->sentAlerts->record(AlertKind::SiteUp, $recovered, $startedOn, $now);

        return $down->count() + $recovered->count();
    }

    /**
     * Incidents of active services of customers not archived, the oldest first.
     *
     * @return Builder<SiteIncident>
     */
    private function watched(): Builder
    {
        $active = fn (Builder $services): Builder => $services
            ->where('status', CustomerServiceStatus::Active)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers->scopes(['notArchived']));

        return SiteIncident::query()
            ->whereHas('item.customerService', Closure::fromCallable($active))
            ->with('item.customerService.customer')
            ->orderBy('started_at')
            ->orderBy('id');
    }
}
