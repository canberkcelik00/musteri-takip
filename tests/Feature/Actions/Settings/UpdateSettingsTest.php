<?php

use App\Actions\Settings\UpdateSettings;
use App\Enums\SettingKey;
use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Validation\ValidationException;

/**
 * @param  array<string, mixed>  $data
 */
function updateSettings(array $data): void
{
    app(UpdateSettings::class)->handle([
        'renewal_lead_days' => 30,
        'notification_email' => null,
        ...$data,
    ]);
}

it('stores the settings', function () {
    updateSettings(['renewal_lead_days' => '45', 'notification_email' => 'sahip@example.com']);

    $settings = app(Settings::class);

    expect($settings->renewalLeadDays())->toBe(45)
        ->and($settings->notificationEmails())->toBe(['sahip@example.com']);
});

it('removes the notification addresses when the field is blank', function () {
    updateSettings(['notification_email' => 'sahip@example.com']);
    updateSettings(['notification_email' => ' , ']);

    expect(Setting::query()->where('key', SettingKey::NotificationEmail->value)->exists())->toBeFalse()
        ->and(app(Settings::class)->notificationEmails())->toBe([]);
});

it('stores several notification addresses once each, however they are separated', function () {
    updateSettings(['notification_email' => " sahip@example.com; ortak@example.com\n muhasebe@example.com,Sahip@example.com "]);

    expect(app(Settings::class)->notificationEmails())->toBe(['sahip@example.com', 'ortak@example.com', 'muhasebe@example.com'])
        ->and(app(Settings::class)->notificationReplyTo())->toBe('sahip@example.com')
        ->and(app(Settings::class)->get(SettingKey::NotificationEmail))->toBe('sahip@example.com, ortak@example.com, muhasebe@example.com');
});

it('accepts the renewal lead day limits', function (int $days) {
    updateSettings(['renewal_lead_days' => $days]);

    expect(app(Settings::class)->renewalLeadDays())->toBe($days);
})->with([1, 365]);

it('rejects an invalid value and writes nothing', function (array $invalid, string $field) {
    updateSettings(['renewal_lead_days' => '45']);
    $stored = Setting::query()->pluck('value', 'key')->all();

    expect(fn () => updateSettings($invalid))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey($field));

    expect(Setting::query()->pluck('value', 'key')->all())->toBe($stored)
        ->and(app(Settings::class)->renewalLeadDays())->toBe(45);
})->with([
    'zero days' => [['renewal_lead_days' => 0], 'renewal_lead_days'],
    'too many days' => [['renewal_lead_days' => 366], 'renewal_lead_days'],
    'text days' => [['renewal_lead_days' => 'abc'], 'renewal_lead_days'],
    'decimal days' => [['renewal_lead_days' => '12.5'], 'renewal_lead_days'],
    'no days' => [['renewal_lead_days' => null], 'renewal_lead_days'],
    'invalid address' => [['notification_email' => 'gecersiz'], 'notification_email'],
    'one invalid address of several' => [['notification_email' => 'sahip@example.com, gecersiz'], 'notification_email'],
    'address list too long' => [['notification_email' => implode(', ', array_map(fn (int $i): string => "adres{$i}@example.com", range(1, 20)))], 'notification_email'],
]);

it('stores the customer reminders switch', function () {
    updateSettings(['customer_reminders_enabled' => true]);

    expect(app(Settings::class)->customerRemindersEnabled())->toBeTrue();

    updateSettings(['customer_reminders_enabled' => false]);

    expect(app(Settings::class)->customerRemindersEnabled())->toBeFalse();
});

it('keeps the customer reminders switch when the data does not carry it', function () {
    updateSettings(['customer_reminders_enabled' => true]);
    updateSettings(['renewal_lead_days' => 20]);

    expect(app(Settings::class)->customerRemindersEnabled())->toBeTrue();
});

it('rejects a customer reminders switch that is not a boolean', function () {
    expect(fn () => updateSettings(['customer_reminders_enabled' => 'belki']))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('customer_reminders_enabled'));

    expect(app(Settings::class)->customerRemindersEnabled())->toBeFalse();
});

it('stores the usage warning percent', function () {
    updateSettings(['usage_warning_percent' => '80']);

    expect(app(Settings::class)->usageWarningPercent())->toBe(80);
});

it('keeps the usage warning percent when the data does not carry it', function () {
    updateSettings(['usage_warning_percent' => 70]);
    updateSettings(['renewal_lead_days' => 20]);

    expect(app(Settings::class)->usageWarningPercent())->toBe(70);
});

it('rejects a usage warning percent outside 1 to 100', function (mixed $percent) {
    expect(fn () => updateSettings(['usage_warning_percent' => $percent]))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('usage_warning_percent'));

    expect(app(Settings::class)->usageWarningPercent())->toBe(90);
})->with([0, 101, 'cok', null]);

it('stores the usage refresh interval as minutes', function (int $value, string $unit, int $minutes) {
    updateSettings(['usage_refresh_value' => $value, 'usage_refresh_unit' => $unit]);

    expect(app(Settings::class)->usageRefreshMinutes())->toBe($minutes);
})->with([
    '30 minutes' => [30, 'minute', 30],
    '4 hours' => [4, 'hour', 240],
    '2 days' => [2, 'day', 2880],
]);

it('keeps the usage refresh interval when the data does not carry it', function () {
    updateSettings(['usage_refresh_value' => 3, 'usage_refresh_unit' => 'hour']);
    updateSettings(['renewal_lead_days' => 20]);

    expect(app(Settings::class)->usageRefreshMinutes())->toBe(180);
});

it('rejects a usage refresh interval under 15 minutes or over 30 days', function (int $value, string $unit) {
    expect(fn () => updateSettings(['usage_refresh_value' => $value, 'usage_refresh_unit' => $unit]))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey('usage_refresh_value'));

    expect(app(Settings::class)->usageRefreshMinutes())->toBe(60);
})->with([
    '10 minutes' => [10, 'minute'],
    '31 days' => [31, 'day'],
    '721 hours' => [721, 'hour'],
]);
