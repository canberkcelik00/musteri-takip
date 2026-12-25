<?php

use App\Actions\Alerts\SendSiteAlerts;
use App\Enums\CustomerServiceStatus;
use App\Enums\ServiceType;
use App\Enums\SettingKey;
use App\Mail\SiteAlertMail;
use App\Models\CatalogService;
use App\Models\CustomerService;
use App\Models\SentAlert;
use App\Models\SiteIncident;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    app(Settings::class)->set(SettingKey::NotificationEmail, 'sahip@example.com, ortak@example.com');
});

/**
 * @param  array<string, mixed>  $incident
 * @param  array<string, mixed>  $service
 */
function alertIncident(string $domain, array $incident = [], array $service = []): SiteIncident
{
    $item = CustomerService::factory()
        ->forCatalogService(CatalogService::factory()->create(['type' => ServiceType::Hosting]))
        ->create($service)
        ->items()->firstOrFail();
    $item->update(['details' => ['domain' => $domain]]);

    return SiteIncident::factory()->create([
        'started_at' => now(),
        ...$incident,
        'customer_service_item_id' => $item->id,
        'domain' => $domain,
    ]);
}

it('e-mails the sites that went down, once, in one e-mail to every address', function () {
    Mail::fake();
    alertIncident('bir.example');
    alertIncident('iki.example');

    expect(app(SendSiteAlerts::class)->handle())->toBe(2)
        ->and(app(SendSiteAlerts::class)->handle())->toBe(0);

    Mail::assertSent(SiteAlertMail::class, 1);
    Mail::assertSent(SiteAlertMail::class, fn (SiteAlertMail $mail): bool => $mail->hasTo('sahip@example.com')
        && $mail->hasTo('ortak@example.com')
        && $mail->down->pluck('domain')->all() === ['bir.example', 'iki.example']);
});

it('e-mails the recovery of an announced outage once', function () {
    Mail::fake();
    $incident = alertIncident('bir.example');
    app(SendSiteAlerts::class)->handle();

    $this->travelTo('2026-06-15 11:00:00');
    $incident->update(['ended_at' => now()]);

    expect(app(SendSiteAlerts::class)->handle())->toBe(1)
        ->and(app(SendSiteAlerts::class)->handle())->toBe(0);

    Mail::assertSent(SiteAlertMail::class, fn (SiteAlertMail $mail): bool => $mail->down->isEmpty() && $mail->recovered->pluck('id')->all() === [$incident->id]);
});

it('says nothing about an outage that ended before it was announced', function () {
    Mail::fake();
    alertIncident('bir.example', ['ended_at' => now()]);

    expect(app(SendSiteAlerts::class)->handle())->toBe(0);

    Mail::assertNothingSent();
});

it('leaves out cancelled services and archived customers', function () {
    Mail::fake();
    alertIncident('iptal.example', service: ['status' => CustomerServiceStatus::Cancelled]);
    alertIncident('arsiv.example')->item->customerService->customer->forceFill(['archived_at' => now()])->save();

    expect(app(SendSiteAlerts::class)->handle())->toBe(0);

    Mail::assertNothingSent();
});

it('does not call it a recovery when the site is no longer watched', function (Closure $change) {
    Mail::fake();
    $incident = alertIncident('bir.example');
    app(SendSiteAlerts::class)->handle();

    $change($incident);
    $incident->update(['ended_at' => now()]);

    expect(app(SendSiteAlerts::class)->handle())->toBe(0);
})->with([
    'service cancelled' => [fn (SiteIncident $incident) => $incident->item->customerService->forceFill(['status' => CustomerServiceStatus::Cancelled])->save()],
    'domain changed' => [fn (SiteIncident $incident) => $incident->item->update(['details' => ['domain' => 'yeni.example']])],
]);

it('tries again when the e-mail could not be sent', function () {
    alertIncident('bir.example');
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP down'));

    expect(fn () => app(SendSiteAlerts::class)->handle())->toThrow(RuntimeException::class)
        ->and(SentAlert::query()->count())->toBe(0);

    Mail::swap(new MailManager(app()));
    Mail::fake();

    expect(app(SendSiteAlerts::class)->handle())->toBe(1);
});

it('sends and records nothing without a notification address', function () {
    Mail::fake();
    app(Settings::class)->set(SettingKey::NotificationEmail, null);
    alertIncident('bir.example');

    expect(app(SendSiteAlerts::class)->handle())->toBe(0)
        ->and(SentAlert::query()->count())->toBe(0);

    Mail::assertNothingSent();
});

it('writes the site and the customer into the e-mail', function () {
    $incident = alertIncident('bir.example', ['reason' => 'HTTP 503']);
    $mail = new SiteAlertMail(collect([$incident]), collect());

    $mail->assertHasSubject(__('alerts.site.subject_down_one', ['domain' => 'bir.example']));

    foreach (['bir.example', 'HTTP 503', route('app.customers.show', $incident->item->customerService->customer_id)] as $text) {
        $mail->assertSeeInHtml($text)->assertSeeInText($text);
    }
});

it('runs on every scheduler call, after the site probe', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn (Event $event): string => (string) $event->command)->values();
    $probe = $commands->search(fn (string $command): bool => str_contains($command, 'app:probe-sites'));
    $alerts = $commands->search(fn (string $command): bool => str_contains($command, 'app:send-site-alerts'));

    expect($alerts)->toBeGreaterThan($probe);

    $this->artisan('app:send-site-alerts')->assertSuccessful();
});
