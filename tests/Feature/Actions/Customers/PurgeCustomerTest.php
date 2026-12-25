<?php

use App\Actions\Customers\PurgeCustomer;
use App\Enums\CustomerServiceStatus;
use App\Enums\Permission;
use App\Exceptions\CustomerNotArchived;
use App\Livewire\Windows\PurgeCustomer as PurgeCustomerWindow;
use App\Models\CalendarEvent;
use App\Models\Charge;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * A customer with one record of every kind that hangs from it.
 */
function customerWithHistory(bool $archived = true): Customer
{
    $customer = Customer::factory()->create();
    Contact::factory()->create(['customer_id' => $customer->id]);
    $service = CustomerService::factory()->for($customer)->create(['status' => CustomerServiceStatus::Cancelled]);
    $charge = Charge::factory()->forCustomerService($service)->create(['amount' => 100000]);
    $payment = Payment::factory()->create(['customer_id' => $customer->id, 'amount' => 100000]);
    PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'charge_id' => $charge->id, 'amount' => 100000]);
    Quote::factory()->create(['customer_id' => $customer->id]);
    Task::factory()->create(['customer_id' => $customer->id]);
    CalendarEvent::factory()->create(['customer_id' => $customer->id]);

    if ($archived) {
        $customer->archive();
    }

    return $customer;
}

/**
 * @return array<class-string, int>
 */
function historyCounts(): array
{
    return collect([Customer::class, Contact::class, CustomerService::class, CustomerServiceItem::class, Charge::class, Payment::class, PaymentAllocation::class, Quote::class, Task::class, CalendarEvent::class])
        ->mapWithKeys(fn (string $model): array => [$model => $model::query()->count()])
        ->all();
}

it('deletes an archived customer with its whole history and nothing else', function () {
    customerWithHistory();
    $others = historyCounts();
    $customer = customerWithHistory();

    app(PurgeCustomer::class)->handle($customer);

    expect(historyCounts())->toBe($others)
        ->and(Customer::query()->find($customer->id))->toBeNull();
});

it('refuses a customer that is not archived', function () {
    $customer = customerWithHistory(archived: false);
    $before = historyCounts();

    expect(fn () => app(PurgeCustomer::class)->handle($customer))->toThrow(CustomerNotArchived::class)
        ->and(historyCounts())->toBe($before);
});

it('deletes nothing when a step fails', function () {
    $customer = customerWithHistory();
    $before = historyCounts();
    Customer::deleting(fn () => throw new RuntimeException('boom'));

    expect(fn () => app(PurgeCustomer::class)->handle($customer))->toThrow(RuntimeException::class)
        ->and(historyCounts())->toBe($before);
});

it('counts what would be deleted', function () {
    expect(app(PurgeCustomer::class)->summary(customerWithHistory()))->toBe([
        'contacts' => 1, 'payments' => 1, 'charges' => 1, 'customerServices' => 1, 'quotes' => 1, 'tasks' => 1, 'calendarEvents' => 1,
    ]);
});

it('deletes through the window only when the short name is typed', function () {
    $this->actingAs(User::factory()->admin()->create());
    $customer = customerWithHistory();

    Livewire::test(PurgeCustomerWindow::class, ['customer' => $customer->id])
        ->set('confirmation', 'yanlış ad')
        ->call('save')
        ->assertHasErrors('confirmation');

    expect($customer->fresh())->not->toBeNull();

    Livewire::test(PurgeCustomerWindow::class, ['customer' => $customer->id])
        ->set('confirmation', " {$customer->short_name} ")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('app.customers.index'));

    expect($customer->fresh())->toBeNull();
});

it('shows the button only on an archived customer with history, to someone with both permissions', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('app.customers.show', customerWithHistory()))->assertOk()->assertSee("name: 'purge-customer'", false);
    $this->get(route('app.customers.show', customerWithHistory(archived: false)))->assertOk()->assertDontSee("name: 'purge-customer'", false);
});

it('keeps the window and the button from a user without one of the permissions', function (Permission $missing) {
    $user = User::factory()->developer()->create();
    $role = Role::findByName('developer');
    $role->syncPermissions([Permission::CustomersManage->value, Permission::MoneyView->value, Permission::MoneyManage->value]);
    $role->revokePermissionTo($missing->value);
    $this->actingAs($user->refresh());
    $customer = customerWithHistory();

    Livewire::test(PurgeCustomerWindow::class, ['customer' => $customer->id])->assertForbidden();
    $this->get(route('app.customers.show', $customer))->assertOk()->assertDontSee("name: 'purge-customer'", false);
})->with([Permission::CustomersManage, Permission::MoneyManage]);
