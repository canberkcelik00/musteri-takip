<?php

namespace App\Mcp\Tools;

use App\Enums\Permission;
use App\Models\CatalogService;
use App\Models\Package;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * The catalog for Claude: the ids that assign-service needs. Archived entries stay out.
 */
#[Description('List the catalog: services (id, type, name, price) and packages (id, name, price), so a service or package can be assigned to a customer with assign-service. Archived ones are left out.')]
#[IsReadOnly]
#[IsIdempotent]
class ListCatalog extends BaseTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function permission(): ?Permission
    {
        return Permission::ServicesView;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $services = CatalogService::query()->notArchived()->orderBy('name')->orderBy('id')->limit(self::MAX_ROWS)->get();
        $packages = Package::query()->notArchived()->orderBy('name')->orderBy('id')->limit(self::MAX_ROWS)->get();

        return Response::structured([
            'services' => $services->map(fn (CatalogService $service): array => [
                'id' => $service->id,
                'type' => $service->type->value,
                'name' => $service->name,
                'price' => self::money(new Money($service->price, $service->currency)),
            ])->all(),
            'packages' => $packages->map(fn (Package $package): array => [
                'id' => $package->id,
                'name' => $package->name,
                'price' => self::money(new Money($package->price, $package->currency)),
            ])->all(),
        ]);
    }
}
