<?php

namespace App\Mcp\Tools;

use App\Services\AdvanceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateAdvanceTool extends AimsTool
{
    protected string $name = 'create_advance';

    protected string $title = 'Create Advance';

    protected string $description = 'Record a booking advance payment linked to one or more rooms so it can later be applied to an invoice.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_name' => $schema->string()->max(255)->description('Guest or customer name paying the advance.')->required(),
            'amount' => $schema->number()->min(0.01)->description('Advance amount in INR (minimum 0.01).')->required(),
            'room_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->min(1)
                ->description('Array of room IDs from get_reference_data associated with this booking.')
                ->required(),
            'date' => $schema->string()->description('Date advance was received in YYYY-MM-DD format (defaults to today).'),
            'booking_date' => $schema->string()->description('Optional check-in / booking date in YYYY-MM-DD format.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID from get_reference_data.'),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (empty($request->get('date'))) {
            $request->merge(['date' => date('Y-m-d')]);
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'room_ids' => ['required', 'array', 'min:1'],
            'room_ids.*' => ['integer', 'exists:rooms,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'booking_date' => ['nullable', 'date_format:Y-m-d'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
        ]);

        $advance = $advanceService->createAdvance($validated);

        return $this->jsonResponse([
            'message' => "Advance #{$advance->id} of ₹" . number_format((float) $advance->amount, 2) . " recorded for {$advance->customer_name}.",
            'advance' => [
                'id' => $advance->id,
                'customer_name' => $advance->customer_name,
                'amount' => round((float) $advance->amount, 2),
                'date' => $advance->date,
                'booking_date' => $advance->booking_date,
                'payment_method_id' => $advance->payment_method_id,
                'payment_method' => $advance->paymentMethod?->name,
                'rooms' => $advance->rooms->map(fn ($r) => [
                    'id' => $r->id,
                    'room_number' => $r->room_number,
                    'room_type' => $r->room_type,
                ])->values()->all(),
                'is_consumed' => (bool) $advance->is_consumed,
            ],
        ]);
    }
}
