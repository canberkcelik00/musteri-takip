<?php

namespace App\Mcp\Tools;

use App\Actions\CatalogServices\DeleteCatalogService as DeleteCatalogServiceAction;
use App\Enums\Permission;
use App\Exceptions\RecordInUse;
use App\Models\CatalogService;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * Removes a catalog service that nothing uses, through DeleteCatalogService; one in a package, on a quote or sold to a
 * customer is refused by the Action (it is archived in the panel).
 */
#[Description('Delete a service from the catalog (id from list-catalog). Only one that is in no package, on no quote and sold to no customer can be deleted; this cannot be undone. One in use is refused and must be archived in the panel.')]
#[IsDestructive]
class DeleteCatalogService extends WriteTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'catalog_service_id' => $schema->integer()->description('The catalog service id.')->required(),
        ];
    }

    protected function permission(): ?Permission
    {
        return Permission::CatalogManage;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $input = $request->validate([
            'catalog_service_id' => ['required', 'integer', 'exists:catalog_services,id'],
        ]);

        $service = CatalogService::query()->findOrFail($input['catalog_service_id']);

        try {
            app(DeleteCatalogServiceAction::class)->handle($service);
        } catch (RecordInUse $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured(['deleted' => true, 'catalog_service_id' => $service->id, 'name' => $service->name]);
    }
}
