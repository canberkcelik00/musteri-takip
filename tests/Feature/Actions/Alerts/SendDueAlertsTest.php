<?php

use App\Actions\Alerts\SendDueAlerts;
use App\Enums\CustomerServiceStatus;
use App\Enums\ServiceType;
use App\Enums\SettingKey;
use App\Mail\DueAlertMail;
use App\Models\CatalogService;
use App\Models\Charge;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\SentAlert;
use App\Support\Settings;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->travelTo('2027-02-10 10:00:00');
    app(Settings::class)->set(SettingKey::NotificationEmail, 'sahip@example.com');
});

/**
 * @param  array<string, mixed>  $attributes
 */
function certificateEnding(string $date, array $attributes = []): CustomerServiceItem
{
    $item = CustomerService::factory()
        ->forCatalogService(CatalogService::factory()->create(['type' => ServiceType::Hosting]))
        ->create(['end_date' => '2028-01-01', ...$attributes])
        ->items()->firstOrFail();
    $item->forceFill(['details' => ['domain' => 'ssl.example']])->save();
    $item->forceFill(['ssl_expires_at' => $date])->save();

    return $item->refresh();
}

it('e-mails a charge due within seven days, once', function () {
    Mail::fake();
    $charge = Charge::factory()->create(['due_date' => '2027-02-17']);
    Charge::factory()->create(['due_date' => '2027-02-18']);

    expect(app(SendDueAlerts::class)->handle())->toBe(1)
        ->and(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertSent(DueAlertMail::class, 1);
    Mail::assertSent(DueAlertMail::class, fn (DueAlertMail $mail): bool => $mail->hasTo('sahip@example.com') && $mail->due->pluck('id')->all() === [$charge->id]);
});

it('announces a charge again when its due date moves, and once more when it becomes overdue', function () {
    Mail::fake();
    $charge = Charge::factory()->create(['due_date' => '2027-02-12']);
    app(SendDueAlerts::class)->handle();

    $charge->update(['due_date' => '2027-02-15']);
    expect(app(SendDueAlerts::class)->handle())->toBe(1);

    $this->travelTo('2027-02-16 10:00:00');
    expect(app(SendDueAlerts::class)->handle())->toBe(1)
        ->and(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertSent(DueAlertMail::class, fn (DueAlertMail $mail): bool => $mail->overdue->pluck('id')->all() === [$charge->id]);
});

it('does not bring back a debt that became overdue more than seven days ago', function () {
    Mail::fake();
    Charge::factory()->create(['due_date' => '2027-02-02']);

    expect(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertNothingSent();
});

it('e-mails a free service and a certificate that end within seven days', function () {
    Mail::fake();
    $free = CustomerService::factory()->create(['is_free' => true, 'end_date' => '2027-02-15']);
    CustomerService::factory()->create(['is_free' => true, 'end_date' => '2027-03-05']);
    $certificate = certificateEnding('2027-02-14');
    certificateEnding('2027-03-20');

    expect(app(SendDueAlerts::class)->handle())->toBe(2)
        ->and(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertSent(DueAlertMail::class, fn (DueAlertMail $mail): bool => $mail->freeServices->pluck('id')->all() === [$free->id]
        && $mail->certificates->pluck('id')->all() === [$certificate->id]);
});

it('leaves out archived customers, cancelled services and paid charges', function () {
    Mail::fake();
    Charge::factory()->create(['due_date' => '2027-02-12'])->customer->forceFill(['archived_at' => now()])->save();
    Charge::factory()->paid()->create(['due_date' => '2027-02-12']);
    certificateEnding('2027-02-14', ['status' => CustomerServiceStatus::Cancelled]);
    CustomerService::factory()->create(['is_free' => true, 'end_date' => '2027-02-15', 'status' => CustomerServiceStatus::Cancelled]);

    expect(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertNothingSent();
});

it('waits until nine in the morning', function () {
    Mail::fake();
    Charge::factory()->create(['due_date' => '2027-02-12']);
    $this->travelTo('2027-02-10 08:59:00');

    expect(app(SendDueAlerts::class)->handle())->toBe(0);

    $this->travelTo('2027-02-10 09:00:00');

    expect(app(SendDueAlerts::class)->handle())->toBe(1);
});

it('says which due renewal cannot be reminded for lack of an address', function () {
    Mail::fake();
    app(Settings::class)->set(SettingKey::CustomerRemindersEnabled, '1');
    $charge = renewalChargeToRemind(['due_date' => '2027-02-15'], ['email' => 'gecersiz']);

    app(SendDueAlerts::class)->handle();

    Mail::assertSent(DueAlertMail::class, fn (DueAlertMail $mail): bool => $mail->withoutReminderAddress === [$charge->id]);
});

it('tries again when the e-mail could not be sent', function () {
    Charge::factory()->create(['due_date' => '2027-02-12']);
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP down'));

    expect(fn () => app(SendDueAlerts::class)->handle())->toThrow(RuntimeException::class)
        ->and(SentAlert::query()->count())->toBe(0);

    Mail::swap(new MailManager(app()));
    Mail::fake();

    expect(app(SendDueAlerts::class)->handle())->toBe(1);
});

it('sends and records nothing without a notification address', function () {
    Mail::fake();
    app(Settings::class)->set(SettingKey::NotificationEmail, null);
    Charge::factory()->create(['due_date' => '2027-02-12']);

    expect(app(SendDueAlerts::class)->handle())->toBe(0)
        ->and(SentAlert::query()->count())->toBe(0);

    Mail::assertNothingSent();
});

it('writes every section into the e-mail', function () {
    Charge::factory()->create(['due_date' => '2027-02-12', 'description' => 'Yaklaşan borç']);
    Charge::factory()->create(['due_date' => '2027-02-08', 'description' => 'Geciken borç']);
    CustomerService::factory()->create(['is_free' => true, 'end_date' => '2027-02-15', 'name' => 'Ücretsiz paket']);
    certificateEnding('2027-02-14');

    $sent = null;
    Mail::fake();
    $this->artisan('app:send-due-alerts')->assertSuccessful();
    Mail::assertSent(DueAlertMail::class, function (DueAlertMail $mail) use (&$sent): bool {
        $sent = $mail;

        return true;
    });

    $sent->assertHasSubject(__('alerts.due.subject', ['count' => 4, 'date' => '10.02.2027']));

    foreach (['Yaklaşan borç', 'Geciken borç', 'Ücretsiz paket', 'ssl.example'] as $text) {
        $sent->assertSeeInHtml($text)->assertSeeInText($text);
    }
});

it('e-mails a domain registration that ends within seven days, once', function () {
    Mail::fake();
    $item = certificateEnding('2027-06-01');
    $item->forceFill(['ssl_expires_at' => null, 'registration_expires_at' => '2027-02-16'])->save();

    expect(app(SendDueAlerts::class)->handle())->toBe(1)
        ->and(app(SendDueAlerts::class)->handle())->toBe(0);

    Mail::assertSent(DueAlertMail::class, fn (DueAlertMail $mail): bool => $mail->domains->pluck('id')->all() === [$item->id] && $mail->certificates->isEmpty());
});

function domainEnding(string $date): CustomerServiceItem
{
    $item = certificateEnding('2027-06-01');
    $item->forceFill(['ssl_expires_at' => null, 'registration_expires_at' => $date])->save();

    return $item->refresh();
}

it('e-mails a domain thirty, seven and one day before its end and once after it', function () {
    Mail::fake();
    domainEnding('2027-03-12');

    foreach (['2027-02-10' => 1, '2027-02-11' => 0, '2027-03-05' => 1, '2027-03-06' => 0, '2027-03-11' => 1, '2027-03-12' => 0, '2027-03-13' => 1, '2027-03-14' => 0] as $day => $expected) {
        $this->travelTo($day.' 10:00:00');

        expect(app(SendDueAlerts::class)->handle())->toBe($expected, $day)
            ->and(app(SendDueAlerts::class)->handle())->toBe(0, $day);
    }

    Mail::assertSent(DueAlertMail::class, 4);
});

it('leaves out a domain that ends in more than thirty days or ended over a week ago', function () {
    Mail::fake();
    domainEnding('2027-03-13');
    domainEnding('2027-02-02');

    expect(app(SendDueAlerts::class)->handle())->toBe(0);
});

it('says in the e-mail that a domain has expired', function () {
    domainEnding('2027-02-09');
    $sent = null;
    Mail::fake();

    app(SendDueAlerts::class)->handle();

    Mail::assertSent(DueAlertMail::class, function (DueAlertMail $mail) use (&$sent): bool {
        $sent = $mail;

        return true;
    });
    $sent->assertSeeInHtml(__('alerts.due.expired'))->assertSeeInText(__('alerts.due.expired'));
});
