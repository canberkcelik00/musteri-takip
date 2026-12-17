<?php

namespace App\Mcp\Tools;

use App\Actions\Charges\UpdateCharge as UpdateChargeAction;
use App\Enums\Permission;
use App\Exceptions\InvalidCharge;
use App\Models\Charge;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/**
 * The "Borcu düzenle" window for Claude, through the same UpdateCharge with the token owner as the editor. Only an
 * open charge can change, and a charge with any allocation keeps its amount (only its due date can move).
 */
#[Description('Edit an open charge (id from list-charges): its amount (minor units, kuruş/cents) and/or due date. A charge that already has a payment or credit applied keeps its amount; only its due date can change. A closed or cancelled charge cannot be edited.')]
#[IsDestructive(false)]
#[IsIdempotent]
class UpdateCharge extends WriteTool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'charge_id' => $schema->integer()->description('The charge id.')->required(),
            'amount_minor' => $schema->integer()->description('The new amount in minor units; the currency does not change.'),
            'due_date' => $schema->string()->description('The new due date as Y-m-d.'),
        ];
    }

    protected function permission(): ?Permission
    {
        return Permission::MoneyManage;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $input = $request->validate([
            'charge_id' => ['required', 'integer', 'exists:charges,id'],
            'amount_minor' => ['nullable', 'integer', 'required_without:due_date'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'required_without:amount_minor'],
        ]);

        $attributes = [];

        if (isset($input['amount_minor'])) {
            $attributes['amount'] = (int) $input['amount_minor'];
        }

        if (isset($input['due_date'])) {
            $attributes['due_date'] = $input['due_date'];
        }

        try {
            $charge = app(UpdateChargeAction::class)->handle($user, Charge::query()->findOrFail($input['charge_id']), $attributes);
        } catch (InvalidCharge $exception) {
            return Response::error($exception->getMessage());
        }

        $charge = Charge::query()->with('customer')->withSum('allocations', 'amount')->findOrFail($charge->id);

        return Response::structured(['charge' => self::chargeRow($charge)]);
    }
}
