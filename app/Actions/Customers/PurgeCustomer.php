<?php

namespace App\Actions\Customers;

use App\Exceptions\CustomerNotArchived;
use App\Models\Customer;
use App\Models\PaymentAllocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Delete an archived customer for good, together with its whole history (U-46): contacts,
 * services, charges, payments, quotes, tasks and calendar events. It cannot be undone. Nothing
 * on a hosting server is touched.
 *
 * Everything goes in one transaction, the referencing rows first; what the database removes with
 * its parent (contacts, service items and their site incidents, quote items, event attendees and
 * reminders) is left to it.
 */
class PurgeCustomer
{
    /**
     * The relations deleted here, referencing ones first: charges point at services, and services
     * at quote items.
     */
    private const array RELATIONS = ['payments', 'charges', 'customerServices', 'quotes', 'tasks', 'calendarEvents'];

    /**
     * How many records of each kind would go.
     *
     * @return array<string, int>
     */
    public function summary(Customer $customer): array
    {
        $counts = [];

        foreach (['contacts', ...self::RELATIONS] as $relation) {
            $counts[$relation] = $customer->{$relation}()->count();
        }

        return $counts;
    }

    /**
     * @throws CustomerNotArchived
     */
    public function handle(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $locked = Customer::query()->lockForUpdate()->find($customer->getKey());

            if ($locked === null) {
                return;
            }

            if (! $locked->isArchived()) {
                throw new CustomerNotArchived;
            }

            PaymentAllocation::query()
                ->whereIn('payment_id', $locked->payments()->select('id'))
                ->orWhereIn('charge_id', $locked->charges()->select('id'))
                ->delete();

            foreach (self::RELATIONS as $relation) {
                /** @var HasMany<Model, Customer> $records */
                $records = $locked->{$relation}();
                $records->delete();
            }

            $locked->delete();
        });
    }
}
