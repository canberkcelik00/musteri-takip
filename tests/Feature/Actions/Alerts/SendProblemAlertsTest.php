<?php

use App\Actions\Alerts\SendProblemAlerts;
use App\Enums\CustomerServiceStatus;
use App\Enums\ServiceType;
use App\Enums\SettingKey;
use App\Mail\ProblemAlertMail;
use App\Models\AccountUsage;
use App\Models\CatalogService;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\SentAlert;
use App\Models\Server;
use App\Models\ServerUsage;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->travelTo('2027-02-10 10:00:00');
    app(Settings::class)->set(SettingKey::NotificationEmail, 'sahip@example.com');
});

/**
 * @param  array<string, mixed>  $service
 */
function strayedItem(array $service = []): CustomerServiceItem
{
    $item = CustomerService::factory()
        ->forCatalogService(CatalogService::factory()->create(['type' => ServiceType::Hosting]))
        ->create($service)
        ->items()->firstOrFail();
    $item->forceFill(['details' => ['domain' => 'tasindi.example']])->save();
    $item->forceFill(['points_to_server' => false])->save();

    return $item->refresh();
}

it('e-mails a moved domain once, and again when it moves a second time', function () {
    Mail::fake();
    $item = strayedItem();

    expect(app(SendProblemAlerts::class)->handle())->toBe(1)
        ->and(app(SendProblemAlerts::class)->handle())->toBe(0);

    $item->forceFill(['points_to_server' => true])->save();
    expect(app(SendProblemAlerts::class)->handle())->toBe(0);

    $item->forceFill(['points_to_server' => false])->save();
    expect(app(SendProblemAlerts::class)->handle())->toBe(1);

    Mail::assertSent(ProblemAlertMail::class, 2);
});

it('leaves out the domains of cancelled services', function () {
    Mail::fake();
    strayedItem(['status' => CustomerServiceStatus::Cancelled]);

    expect(app(SendProblemAlerts::class)->handle())->toBe(0);
});

it('e-mails a server only after its reads have been failing for three hours', function () {
    Mail::fake();
    $server = Server::factory()->create();
    $usage = ServerUsage::factory()->create([
        'server_id' => $server->id,
        'refreshed_at' => '2027-02-10 08:00:00',
        'failed_at' => '2027-02-10 09:00:00',
    ]);

    expect(app(SendProblemAlerts::class)->handle())->toBe(0);

    $this->travelTo('2027-02-10 11:00:00');

    expect(app(SendProblemAlerts::class)->handle())->toBe(1)
        ->and(app(SendProblemAlerts::class)->handle())->toBe(0);

    Mail::assertSent(ProblemAlertMail::class, fn (ProblemAlertMail $mail): bool => $mail->servers->pluck('id')->all() === [$server->id]);

    $usage->update(['refreshed_at' => now(), 'failed_at' => null]);
    app(SendProblemAlerts::class)->handle();

    expect(SentAlert::query()->count())->toBe(0);
});

it('judges a cPanel server by its most recently tried account, not by a forgotten one', function () {
    Mail::fake();
    $server = Server::factory()->create();
    AccountUsage::factory()->create(['server_id' => $server->id, 'refreshed_at' => '2027-01-01 08:00:00', 'failed_at' => null]);
    AccountUsage::factory()->create(['server_id' => $server->id, 'refreshed_at' => '2027-02-09 08:00:00', 'failed_at' => '2027-02-10 09:00:00']);

    expect(app(SendProblemAlerts::class)->handle())->toBe(1);
});

it('e-mails a customer service whose renewal failed, once', function () {
    Mail::fake();
    $service = CustomerService::factory()->create(['name' => 'Kurumsal Paket']);
    app(Settings::class)->markSchedulerRun(now(), [$service->id]);

    expect(app(SendProblemAlerts::class)->handle())->toBe(1)
        ->and(app(SendProblemAlerts::class)->handle())->toBe(0);

    Mail::assertSent(ProblemAlertMail::class, fn (ProblemAlertMail $mail): bool => $mail->services->pluck('id')->all() === [$service->id]);
});

it('writes every section into the e-mail', function () {
    $service = CustomerService::factory()->create(['name' => 'Kurumsal Paket']);
    $server = Server::factory()->create(['name' => 'Ana sunucu']);
    $server->setAttribute('last_read_at', null);

    $mail = new ProblemAlertMail(collect([strayedItem()]), collect([$server]), collect([$service]));
    $mail->assertHasSubject(__('alerts.problem.subject', ['count' => 3]));

    foreach (['tasindi.example', 'Ana sunucu', 'Kurumsal Paket'] as $text) {
        $mail->assertSeeInHtml($text)->assertSeeInText($text);
    }

    $this->artisan('app:send-problem-alerts')->assertSuccessful();
});
