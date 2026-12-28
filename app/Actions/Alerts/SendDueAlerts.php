<?php

namespace App\Actions\Alerts;

use App\Actions\Reminders\SendRenewalReminders;
use App\Enums\AlertKind;
use App\Enums\ChargeStatus;
use App\Enums\CustomerServiceStatus;
use App\Mail\DueAlertMail;
use App\Models\Charge;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail what comes due (U-45), everything new in one e-mail: open charges due within
 * {@see self::DAYS_AHEAD} days, free services and certificates ending within as many days, and charges that just
 * became overdue. Domain registrations are announced four times (G-19.5): {@see self::DOMAIN_DAYS_AHEAD},
 * {@see self::DAYS_AHEAD} and one day before the end, and once after it. Each record is announced once per date and
 * stage ("henüz yapılmadıysa yap"), from {@see self::SEND_FROM} on, so nothing arrives in the middle of the night.
 *
 * Only charges overdue for at most {@see self::DAYS_AHEAD} days are announced, so an old debt does
 * not come back as news; "Bugün" keeps listing it. A failed send records nothing.
 */
class SendDueAlerts
{
    public const int DAYS_AHEAD = 7;

    public const int DOMAIN_DAYS_AHEAD = 30;

    public const string SEND_FROM = '09:00';

    public function __construct(
        private readonly Settings $settings,
        private readonly SentAlerts $sentAlerts,
    ) {}

    /**
     * @return int the number of records e-mailed
     */
    public function handle(): int
    {
        $recipients = $this->settings->notificationEmails();
        $now = Carbon::now(config('app.timezone'))->startOfSecond();

        if ($recipients === [] || $now->lt($now->copy()->setTimeFromTimeString(self::SEND_FROM))) {
            return 0;
        }

        $today = $now->copy()->startOfDay();
        $dueDate = fn (Charge $charge): CarbonInterface => $charge->due_date;
        $endDate = fn (CustomerService $service): CarbonInterface => $service->end_date;
        $sslDate = fn (CustomerServiceItem $item): CarbonInterface => $item->ssl_expires_at;
        $domainDate = fn (CustomerServiceItem $item): CarbonInterface => $item->registration_expires_at;

        $due = $this->sentAlerts->unsent(AlertKind::ChargeDue, $this->dueCharges($today), $dueDate);
        $overdue = $this->sentAlerts->unsent(AlertKind::ChargeOverdue, $this->overdueCharges($today), $dueDate);
        $free = $this->sentAlerts->unsent(AlertKind::FreeServiceEnding, $this->freeServices(), $endDate);
        $certificates = $this->sentAlerts->unsent(AlertKind::SslExpiring, $this->certificates($today), $sslDate);

        $domainStages = array_map(
            fn (array $stage): array => [$stage[0], $this->sentAlerts->unsent($stage[0], $this->domains($today, $stage[1], $stage[2]), $domainDate)],
            [
                [AlertKind::DomainExpired, -self::DAYS_AHEAD, -1],
                [AlertKind::DomainExpiringDay, 0, 1],
                [AlertKind::DomainExpiringWeek, 2, self::DAYS_AHEAD],
                [AlertKind::DomainExpiring, self::DAYS_AHEAD + 1, self::DOMAIN_DAYS_AHEAD],
            ],
        );
        $domains = collect($domainStages)->flatMap(fn (array $stage): Collection => $stage[1])->values();

        $count = $due->count() + $overdue->count() + $free->count() + $certificates->count() + $domains->count();

        if ($count === 0) {
            return 0;
        }

        Mail::to($recipients)->send(new DueAlertMail($due, $overdue, $free, $certificates, $domains, $this->withoutReminderAddress($due), $now));

        $this->sentAlerts->record(AlertKind::ChargeDue, $due, $dueDate, $now);
        $this->sentAlerts->record(AlertKind::ChargeOverdue, $overdue, $dueDate, $now);
        $this->sentAlerts->record(AlertKind::FreeServiceEnding, $free, $endDate, $now);
        $this->sentAlerts->record(AlertKind::SslExpiring, $certificates, $sslDate, $now);

        foreach ($domainStages as [$kind, $items]) {
            $this->sentAlerts->record($kind, $items, $domainDate, $now);
        }

        return $count;
    }

    /**
     * @return Collection<int, Charge>
     */
    private function dueCharges(Carbon $today): Collection
    {
        return $this->charges(Charge::query()
            ->where('status', ChargeStatus::Open)
            ->whereDate('due_date', '>=', $today)
            ->whereDate('due_date', '<=', $today->copy()->addDays(self::DAYS_AHEAD)));
    }

    /**
     * @return Collection<int, Charge>
     */
    private function overdueCharges(Carbon $today): Collection
    {
        return $this->charges(Charge::query()
            ->overdue()
            ->whereDate('due_date', '>=', $today->copy()->subDays(self::DAYS_AHEAD)));
    }

    /**
     * @param  Builder<Charge>  $query
     * @return Collection<int, Charge>
     */
    private function charges(Builder $query): Collection
    {
        return $query
            ->unarchivedCustomer()
            ->with(['customer.primaryContact', 'customerService'])
            ->withSum('allocations', 'amount')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * @return Collection<int, CustomerService>
     */
    private function freeServices(): Collection
    {
        return CustomerService::query()
            ->awaitingFreeDecision(self::DAYS_AHEAD)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers->scopes(['notArchived']))
            ->with('customer')
            ->orderBy('end_date')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * Certificates that end within the coming days, or ended within the past ones.
     *
     * @return Collection<int, CustomerServiceItem>
     */
    private function certificates(Carbon $today): Collection
    {
        return $this->itemsEnding('ssl_expires_at', $today, -self::DAYS_AHEAD, self::DAYS_AHEAD);
    }

    /**
     * Domain registrations whose end is between $from and $to days from today (negative: already ended).
     *
     * @return Collection<int, CustomerServiceItem>
     */
    private function domains(Carbon $today, int $from, int $to): Collection
    {
        return $this->itemsEnding('registration_expires_at', $today, $from, $to);
    }

    /**
     * @return Collection<int, CustomerServiceItem>
     */
    private function itemsEnding(string $column, Carbon $today, int $from, int $to): Collection
    {
        return CustomerServiceItem::query()
            ->whereDate($column, '>=', $today->copy()->addDays($from))
            ->whereDate($column, '<=', $today->copy()->addDays($to))
            ->whereHas('customerService', fn (Builder $services): Builder => $services
                ->where('status', CustomerServiceStatus::Active)
                ->whereHas('customer', fn (Builder $customers): Builder => $customers->scopes(['notArchived'])))
            ->with('customerService.customer')
            ->orderBy($column)
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * The ids of the due renewal charges whose customer cannot be reminded for lack of a valid
     * primary contact address; none while the reminders are off.
     *
     * @param  Collection<int, Charge>  $due
     * @return list<int>
     */
    private function withoutReminderAddress(Collection $due): array
    {
        if (! $this->settings->customerRemindersEnabled()) {
            return [];
        }

        return $due
            ->filter(fn (Charge $charge): bool => $charge->is_renewal
                && $charge->reminder_sent_at === null
                && SendRenewalReminders::recipientFor($charge) === null)
            ->map(fn (Charge $charge): int => $charge->id)
            ->values()
            ->all();
    }
}
