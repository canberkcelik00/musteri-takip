<?php

namespace App\Mcp\Tools;

use App\Actions\CatalogServices\CreateCatalogService as CreateCatalogServiceAction;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Enums\ServiceType;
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
 * "Add a service to the catalog" for Claude, through the same CreateCatalogService as the catalog window. The type's
 * detail fields (provider, disk space, ...) are not offered; they can be filled in the panel.
 */
#[Description('Add a service to the catalog (a thing that can be sold to customers). The price is in minor units (kuruş/cents) of the given currency.')]
#[IsDestructive(false)]
class CreateCatalogService extends WriteTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(array_column(ServiceType::cases(), 'value'))->required(),
            'name' => $schema->string()->description('The service name, at most 255 characters.')->required(),
            'price_minor' => $schema->integer()->description('The yearly price in minor units, e.g. 150000 for 1.500 TL.')->required(),
            'currency' => $schema->string()->enum(array_column(Currency::cases(), 'value'))->required(),
            'notes' => $schema->string()->description('A note, at most 5000 characters.'),
        ];
    }

    protected function permission(): ?Permission
    {
        return Permission::CatalogManage;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $input = $request->validate([
            'type' => ['required', Rule::enum(ServiceType::class)],
            'name' => ['required', 'string', 'max:255'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $note = trim($input['notes'] ?? '');

        $service = app(CreateCatalogServiceAction::class)->handle([
            'type' => ServiceType::from($input['type']),
            'name' => trim($input['name']),
            'price' => (int) $input['price_minor'],
            'currency' => Currency::from($input['currency']),
            'notes' => $note === '' ? null : $note,
        ]);

        return Response::structured([
            'id' => $service->id,
            'type' => $service->type->value,
            'name' => $service->name,
            'price' => self::money(new Money($service->price, $service->currency)),
        ]);
    }
}
