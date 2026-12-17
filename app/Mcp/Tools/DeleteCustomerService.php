<?php

namespace App\Mcp\Tools;

use App\Actions\CustomerServices\DeleteCustomerService as DeleteCustomerServiceAction;
use App\Enums\Permission;
use App\Exceptions\RecordInUse;
use App\Models\CustomerService;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * Removes a service a customer was given by mistake, through DeleteCustomerService: only one that has no charge goes;
 * the Action refuses the rest (they are cancelled in the panel), so history is kept.
 */
#[Description('Delete a service assigned to a customer (id from customer-card). Only a service that has no charge can be deleted; this cannot be undone. A service with a charge is refused and must be cancelled in the panel.')]
#[IsDestructive]
class DeleteCustomerService extends WriteTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_service_id' => $schema->integer()->description('The customer service id.')->required(),
        ];
    }

    protected function permission(): ?Permission
    {
        return Permission::ServicesManage;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $input = $request->validate([
            'customer_service_id' => ['required', 'integer', 'exists:customer_services,id'],
        ]);

        $service = CustomerService::query()->with('customer')->findOrFail($input['customer_service_id']);

        try {
            app(DeleteCustomerServiceAction::class)->handle($service);
        } catch (RecordInUse $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured([
            'deleted' => true,
            'customer_service_id' => $service->id,
            'name' => $service->name,
            'customer' => $service->customer->short_name,
        ]);
    }
}
