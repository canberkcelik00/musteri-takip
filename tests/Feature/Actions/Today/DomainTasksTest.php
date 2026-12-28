<?php

use App\Actions\Today\ListTodayTasks;
use App\Enums\CustomerServiceStatus;
use App\Enums\Permission;
use App\Enums\ServiceType;
use App\Livewire\Pages\Today;
use App\Models\CatalogService;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => $this->travelTo('2026-12-01 10:00:00'));

/**
 * A domain service whose own end is a year away, so only the registry date can bring it up.
 *
 * @param  array<string, mixed>  $attributes
 */
function registeredDomain(string $expiresOn, array $attributes = []): CustomerServiceItem
{
    $item = CustomerService::factory()
        ->forCatalogService(CatalogService::factory()->create(['type' => ServiceType::Domain]))
        ->create(['start_date' => '2026-11-27', 'end_date' => '2027-11-27', ...$attributes])
        ->items()->firstOrFail();
    $item->forceFill(['details' => ['domain' => 'ornek.com.tr']])->save();
    $item->forceFill(['registration_expires_at' => $expiresOn])->save();

    return $item->refresh();
}

function endingDomains(?User $user = null): array
{
    return app(ListTodayTasks::class)->handle($user ?? User::factory()->admin()->create())['domains'];
}

it('lists a registration ending within thirty days or already ended, soonest first', function () {
    $last = registeredDomain('2026-12-31');
    $expired = registeredDomain('2026-11-01');
    registeredDomain('2027-01-01');

    $section = endingDomains();

    expect($section['items']->pluck('id')->all())->toBe([$expired->id, $last->id])
        ->and($section['total'])->toBe(2);
});

it('drops the row once the registry answers with a later date', function () {
    $item = registeredDomain('2026-12-05');

    $item->forceFill(['registration_expires_at' => '2027-12-05'])->saveQuietly();

    expect(endingDomains()['total'])->toBe(0);
});

it('leaves out cancelled services and archived customers', function () {
    registeredDomain('2026-12-05', ['status' => CustomerServiceStatus::Cancelled]);
    registeredDomain('2026-12-05')->customerService->customer->forceFill(['archived_at' => now()])->save();

    expect(endingDomains()['total'])->toBe(0);
});

it('is empty without services.view', function () {
    registeredDomain('2026-12-05');
    $user = User::factory()->developer()->create();
    RoleModel::findByName('developer')->revokePermissionTo(Permission::ServicesView->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(endingDomains($user->fresh())['total'])->toBe(0);
});

it('shows the domain on the page with the days left and a link to the customer', function () {
    $item = registeredDomain('2026-12-09');

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Today::class)
        ->assertSee(__('today.domain_subject', ['domain' => 'ornek.com.tr']))
        ->assertSee(__('today.domain_days_left', ['count' => 8]))
        ->assertSee('09.12.2026')
        ->assertSeeHtml(route('app.customers.show', $item->customerService->customer_id));
});
