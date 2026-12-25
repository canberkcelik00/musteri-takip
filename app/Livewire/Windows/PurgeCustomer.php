<?php

namespace App\Livewire\Windows;

use App\Actions\Customers\PurgeCustomer as PurgeCustomerAction;
use App\Enums\Permission;
use App\Exceptions\CustomerNotArchived;
use App\Livewire\Concerns\AuthorizesPermission;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Kalıcı olarak sil": deletes an archived customer with its history through PurgeCustomer. It
 * lists what would go and asks for the customer's short name, so it cannot happen by a stray
 * click. Money records go too, so it needs the money permission besides the customers one.
 */
class PurgeCustomer extends Component
{
    use AuthorizesPermission;

    #[Locked]
    public int $customerId = 0;

    public string $confirmation = '';

    public function mount(int $customer): void
    {
        $this->authorizePermission(Permission::CustomersManage);

        $this->customerId = Customer::query()->findOrFail($customer)->id;
    }

    public function save(PurgeCustomerAction $purgeCustomer): void
    {
        $this->authorizePermission(Permission::CustomersManage);

        $customer = Customer::query()->findOrFail($this->customerId);

        if (trim($this->confirmation) !== trim($customer->short_name)) {
            throw ValidationException::withMessages(['confirmation' => __('customers.purge_name_mismatch')]);
        }

        try {
            $purgeCustomer->handle($customer);
        } catch (CustomerNotArchived $exception) {
            $this->addError('form', $exception->getMessage());

            return;
        }

        $this->dispatch('close-window');
        $this->dispatch('notify', message: __('customers.purged'));
        $this->redirect(route('app.customers.index'));
    }

    public function render(PurgeCustomerAction $purgeCustomer): View
    {
        $customer = Customer::query()->find($this->customerId);

        return view('livewire.windows.purge-customer', [
            'name' => $customer?->short_name,
            'counts' => $customer === null ? [] : array_filter($purgeCustomer->summary($customer)),
        ]);
    }
}
