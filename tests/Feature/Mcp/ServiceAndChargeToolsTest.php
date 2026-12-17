<?php

use App\Enums\ChargeStatus;
use App\Enums\McpAccess;
use App\Enums\Permission;
use App\Mcp\Tools\AssignService;
use App\Mcp\Tools\CreateCatalogService;
use App\Mcp\Tools\DeleteCatalogService;
use App\Mcp\Tools\DeleteCustomerService;
use App\Mcp\Tools\ListCatalog;
use App\Mcp\Tools\UpdateCharge;
use App\Models\CatalogService;
use App\Models\Charge;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Illuminate\Testing\Fluent\AssertableJson;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2026-10-28 10:00');
});

$writeTools = [
    CreateCatalogService::class => [],
    AssignService::class => ['customer_id' => 1],
    UpdateCharge::class => ['charge_id' => 1, 'amount_minor' => 1000],
    DeleteCustomerService::class => ['customer_service_id' => 1],
    DeleteCatalogService::class => ['catalog_service_id' => 1],
];

it('hides and refuses the new write tools on a read-only connection', function (string $tool, array $arguments) {
    $admin = User::factory()->admin()->create();
    $service = CustomerService::factory()->create();

    mcpAs($admin)->tools()->assertNotRegistered($tool);
    mcpAs($admin)->tool($tool, $arguments)->assertHasErrors();
    mcpAs($admin, McpAccess::ReadWrite)->tools()->assertRegistered($tool);

    expect($service->fresh())->not->toBeNull();
})->with(array_map(null, array_keys($writeTools), array_values($writeTools)));

it('hides the tools from a role without the permission', function (string $tool, Permission $permission) {
    $user = User::factory()->developer()->create();
    Role::findByName('developer')->revokePermissionTo($permission->value);
    $user->refresh();

    mcpAs($user, McpAccess::ReadWrite)->tools()->assertNotRegistered($tool);
})->with([
    [CreateCatalogService::class, Permission::CatalogManage],
    [DeleteCatalogService::class, Permission::CatalogManage],
    [AssignService::class, Permission::ServicesManage],
    [DeleteCustomerService::class, Permission::ServicesManage],
    [UpdateCharge::class, Permission::MoneyManage],
    [ListCatalog::class, Permission::ServicesView],
]);

it('does not let a developer touch money', function () {
    $charge = Charge::factory()->create(['amount' => 100000]);

    mcpAs(User::factory()->developer()->create(), McpAccess::ReadWrite)
        ->tool(UpdateCharge::class, ['charge_id' => $charge->id, 'amount_minor' => 5000])
        ->assertHasErrors();

    expect($charge->fresh()->amount)->toBe(100000);
});

it('lists the unarchived catalog services and packages', function () {
    CatalogService::factory()->create(['name' => 'Hosting S', 'price' => 150000]);
    CatalogService::factory()->archived()->create(['name' => 'Eski']);
    Package::factory()->create(['name' => 'Paket A']);

    mcpAs(User::factory()->admin()->create())
        ->tool(ListCatalog::class)
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->has('services', 1)
            ->where('services.0.name', 'Hosting S')
            ->where('services.0.price.amount_minor', 150000)
            ->has('packages', 1)
            ->where('packages.0.name', 'Paket A'));
});

it('adds a catalog service as the panel does', function () {
    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(CreateCatalogService::class, ['type' => 'domain', 'name' => '  .com.tr alan adı  ', 'price_minor' => 45000, 'currency' => 'TRY', 'notes' => ' not '])
        ->assertOk();

    expect(CatalogService::query()->sole())
        ->name->toBe('.com.tr alan adı')
        ->price->toBe(45000)
        ->notes->toBe('not');
});

it('rejects a bad catalog service input', function (array $input) {
    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(CreateCatalogService::class, $input)
        ->assertHasErrors();

    expect(CatalogService::query()->count())->toBe(0);
})->with([
    'unknown type' => [['type' => 'x', 'name' => 'A', 'price_minor' => 1, 'currency' => 'TRY']],
    'unknown currency' => [['type' => 'domain', 'name' => 'A', 'price_minor' => 1, 'currency' => 'XXX']],
    'negative price' => [['type' => 'domain', 'name' => 'A', 'price_minor' => -1, 'currency' => 'TRY']],
    'no name' => [['type' => 'domain', 'price_minor' => 1, 'currency' => 'TRY']],
]);

it('assigns a catalog service with its first charge', function () {
    $customer = Customer::factory()->create(['short_name' => 'Acme']);
    $catalog = CatalogService::factory()->create(['name' => 'Hosting S', 'price' => 120000]);

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(AssignService::class, ['customer_id' => $customer->id, 'catalog_service_id' => $catalog->id, 'start_date' => '2026-11-01'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->where('customer_service.customer', 'Acme')
            ->where('customer_service.end_date', '2027-11-01')
            ->has('charges', 1)
            ->where('charges.0.amount.amount_minor', 120000)
            ->etc());

    expect(CustomerService::query()->sole())->customer_id->toBe($customer->id)
        ->and(Charge::query()->sole())->status->toBe(ChargeStatus::Open);
});

it('assigns a package with a given price and no first charge', function () {
    $customer = Customer::factory()->create();
    $package = Package::factory()->withCatalogServices()->create();

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(AssignService::class, ['customer_id' => $customer->id, 'package_id' => $package->id, 'price_minor' => 99900, 'currency' => 'USD', 'create_first_charge' => false])
        ->assertOk();

    expect(CustomerService::query()->sole())->price->toBe(99900)
        ->and(Charge::query()->count())->toBe(0);
});

it('creates no charge for a free service', function () {
    $customer = Customer::factory()->create();
    $catalog = CatalogService::factory()->create();

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(AssignService::class, ['customer_id' => $customer->id, 'catalog_service_id' => $catalog->id, 'price_minor' => 0, 'is_free' => true])
        ->assertOk();

    expect(CustomerService::query()->sole())->is_free->toBeTrue()
        ->and(Charge::query()->count())->toBe(0);
});

it('refuses a bad assignment', function (Closure $input) {
    $customer = Customer::factory()->create();
    $catalog = CatalogService::factory()->create();
    $package = Package::factory()->withCatalogServices()->create();

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(AssignService::class, $input($customer, $catalog, $package))
        ->assertHasErrors();

    expect(CustomerService::query()->count())->toBe(0)->and(Charge::query()->count())->toBe(0);
})->with([
    'neither service nor package' => [fn ($c) => ['customer_id' => $c->id]],
    'both service and package' => [fn ($c, $s, $p) => ['customer_id' => $c->id, 'catalog_service_id' => $s->id, 'package_id' => $p->id]],
    'archived customer' => [function ($c, $s) {
        $c->forceFill(['archived_at' => now()])->save();

        return ['customer_id' => $c->id, 'catalog_service_id' => $s->id];
    }],
    'archived catalog service' => [function ($c, $s) {
        $s->forceFill(['archived_at' => now()])->save();

        return ['customer_id' => $c->id, 'catalog_service_id' => $s->id];
    }],
    'period already ended' => [fn ($c, $s) => ['customer_id' => $c->id, 'catalog_service_id' => $s->id, 'start_date' => '2025-01-01']],
    'zero price, not free' => [fn ($c, $s) => ['customer_id' => $c->id, 'catalog_service_id' => $s->id, 'price_minor' => 0]],
    'unknown customer' => [fn ($c, $s) => ['customer_id' => 99999, 'catalog_service_id' => $s->id]],
]);

it('edits the amount and due date of an open charge', function () {
    $charge = Charge::factory()->create(['amount' => 100000, 'due_date' => '2026-11-01']);
    $admin = User::factory()->admin()->create();

    mcpAs($admin, McpAccess::ReadWrite)
        ->tool(UpdateCharge::class, ['charge_id' => $charge->id, 'amount_minor' => 125000, 'due_date' => '2026-12-01'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->where('charge.amount.amount_minor', 125000)
            ->where('charge.due_date', '2026-12-01')
            ->etc());

    expect($charge->fresh())->amount->toBe(125000)->updated_by->toBe($admin->id);
});

it('keeps the amount of a charge with an allocation but moves its due date', function () {
    $charge = Charge::factory()->create(['amount' => 100000, 'due_date' => '2026-11-01']);
    $payment = Payment::factory()->create(['customer_id' => $charge->customer_id, 'amount' => 30000, 'currency' => $charge->currency]);
    PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'charge_id' => $charge->id, 'amount' => 30000]);

    $tool = fn (array $input) => mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(UpdateCharge::class, ['charge_id' => $charge->id, ...$input]);

    $tool(['amount_minor' => 50000])->assertHasErrors();
    expect($charge->fresh()->amount)->toBe(100000);

    $tool(['due_date' => '2026-12-15'])->assertOk();
    expect($charge->fresh())->amount->toBe(100000)->due_date->toDateString()->toBe('2026-12-15');
});

it('does not edit a closed or cancelled charge, nor with bad input', function (Closure $make, array $input) {
    $charge = $make();

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(UpdateCharge::class, ['charge_id' => $charge->id, ...$input])
        ->assertHasErrors();

    expect($charge->fresh()->amount)->toBe(100000);
})->with([
    'paid' => [fn () => Charge::factory()->paid()->create(['amount' => 100000]), ['amount_minor' => 5000]],
    'cancelled' => [fn () => Charge::factory()->cancelled()->create(['amount' => 100000]), ['due_date' => '2026-12-01']],
    'zero amount' => [fn () => Charge::factory()->create(['amount' => 100000]), ['amount_minor' => 0]],
    'nothing to change' => [fn () => Charge::factory()->create(['amount' => 100000]), []],
    'bad date' => [fn () => Charge::factory()->create(['amount' => 100000]), ['due_date' => '01.12.2026']],
]);

it('deletes a customer service that has no charge', function () {
    $service = CustomerService::factory()->create(['name' => 'Yanlış hizmet']);

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(DeleteCustomerService::class, ['customer_service_id' => $service->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json->where('deleted', true)->where('name', 'Yanlış hizmet')->etc());

    expect(CustomerService::query()->count())->toBe(0);
});

it('refuses to delete a customer service that has a charge', function () {
    $service = CustomerService::factory()->create();
    Charge::factory()->forCustomerService($service)->create();

    mcpAs(User::factory()->admin()->create(), McpAccess::ReadWrite)
        ->tool(DeleteCustomerService::class, ['customer_service_id' => $service->id])
        ->assertHasErrors();

    expect($service->fresh())->not->toBeNull();
});

it('deletes an unused catalog service and refuses one in use', function () {
    $unused = CatalogService::factory()->create();
    $used = CustomerService::factory()->create()->catalogService;
    $admin = User::factory()->admin()->create();

    mcpAs($admin, McpAccess::ReadWrite)->tool(DeleteCatalogService::class, ['catalog_service_id' => $unused->id])->assertOk();
    mcpAs($admin, McpAccess::ReadWrite)->tool(DeleteCatalogService::class, ['catalog_service_id' => $used->id])->assertHasErrors();

    expect(CatalogService::query()->find($unused->id))->toBeNull()
        ->and(CatalogService::query()->find($used->id))->not->toBeNull();
});

it('rejects an unknown id on the delete tools', function () {
    $admin = User::factory()->admin()->create();

    mcpAs($admin, McpAccess::ReadWrite)->tool(DeleteCustomerService::class, ['customer_service_id' => 99999])->assertHasErrors();
    mcpAs($admin, McpAccess::ReadWrite)->tool(DeleteCatalogService::class, ['catalog_service_id' => 99999])->assertHasErrors();
});
