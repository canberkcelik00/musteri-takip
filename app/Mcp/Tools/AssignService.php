<?php

namespace App\Mcp\Tools;

use App\Actions\CustomerServices\AssignCustomerService;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Exceptions\InvalidCharge;
use App\Exceptions\InvalidCustomerService;
use App\Models\CatalogService;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * The "Hizmet ekle" window for Claude, through the same AssignCustomerService: the name, price and currency come from
 * the catalog unless given, and the first period's charge is created unless the service is free or the charge is
 * skipped. The per-item details (domain, license key, ...) are not offered; they can be filled in the panel.
 */
#[Description('Assign a catalog service or a package (ids from list-catalog) to a customer (id from search-customers). Exactly one of catalog_service_id and package_id. The first period (12 months from start_date) gets its charge unless is_free is true or create_first_charge is false. Price and currency default to the catalog\'s; the price is in minor units.')]
#[IsDestructive(false)]
class AssignService extends WriteTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('The customer; an archived customer cannot get a service.')->required(),
            'catalog_service_id' => $schema->integer()->description('The catalog service to assign.'),
            'package_id' => $schema->integer()->description('The package to assign.'),
            'start_date' => $schema->string()->description('The period start as Y-m-d; defaults to today. A period that has already ended is rejected.'),
            'price_minor' => $schema->integer()->description('The yearly price in minor units; defaults to the catalog price.'),
            'currency' => $schema->string()->enum(array_column(Currency::cases(), 'value'))->description('Defaults to the catalog currency.'),
            'is_free' => $schema->boolean()->description('A free service has no charge. Default false.'),
            'create_first_charge' => $schema->boolean()->description('Set false to skip the first charge (an existing service moved from Excel). Default true.'),
            'notes' => $schema->string()->description('A note, at most 5000 characters.'),
        ];
    }

    protected function permission(): ?Permission
    {
        return Permission::ServicesManage;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $input = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'catalog_service_id' => ['nullable', 'integer', 'required_without:package_id', 'prohibits:package_id', Rule::exists('catalog_services', 'id')->whereNull('archived_at')],
            'package_id' => ['nullable', 'integer', 'required_without:catalog_service_id', 'prohibits:catalog_service_id', Rule::exists('packages', 'id')->whereNull('archived_at')],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'price_minor' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'is_free' => ['nullable', 'boolean'],
            'create_first_charge' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $customer = Customer::query()->findOrFail($input['customer_id']);
        $sold = isset($input['package_id'])
            ? Package::query()->findOrFail($input['package_id'])
            : CatalogService::query()->findOrFail($input['catalog_service_id']);
        $note = trim($input['notes'] ?? '');

        $attributes = [
            'start_date' => $input['start_date'] ?? today()->toDateString(),
            'is_free' => (bool) ($input['is_free'] ?? false),
            'create_first_charge' => (bool) ($input['create_first_charge'] ?? true),
            'notes' => $note === '' ? null : $note,
        ];

        if (isset($input['price_minor'])) {
            $attributes['price'] = (int) $input['price_minor'];
        }

        if (isset($input['currency'])) {
            $attributes['currency'] = Currency::from($input['currency']);
        }

        try {
            $service = app(AssignCustomerService::class)->handle($customer, $sold, $attributes);
        } catch (InvalidCustomerService|InvalidCharge $exception) {
            return Response::error($exception->getMessage());
        }

        $charges = $service->charges()->orderBy('id')->get();

        return Response::structured([
            'customer_service' => [
                'id' => $service->id,
                'customer_id' => $customer->id,
                'customer' => $customer->short_name,
                'name' => $service->name,
                'start_date' => $service->start_date->toDateString(),
                'end_date' => $service->end_date->toDateString(),
                'free' => $service->is_free,
                'price' => self::money(new Money($service->price, $service->currency)),
            ],
            'charges' => $charges->map(fn ($charge): array => [
                'id' => $charge->id,
                'description' => $charge->description,
                'due_date' => $charge->due_date->toDateString(),
                'status' => $charge->status->value,
                'amount' => self::money(new Money($charge->amount, $charge->currency)),
            ])->all(),
        ]);
    }
}
