<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Services\AdvanceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateAdvancesTool extends AimsTool
{
    protected string $name = 'create_advances';

    protected string $title = 'Create Advances (Batch)';

    protected string $description = 'Record 1 to 20 booking advance payments atomically in a single call (each accepting room_numbers/gst_percentage/payment_method or IDs, optional check-in/check-out dates, source, and guest_phone). Preferred whenever recording multiple advances at once.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'advances' => $schema->array()
                ->items($schema->object([
                    'customer_name' => $schema->string()->max(255)->description('Guest or customer name paying the advance (optional if client_id is provided).'),
                    'client_id' => $schema->integer()->min(1)->description('Optional registered Client ID (use for B2B GST bookings so the advance matches the checkout invoice contact in Zoho Books).'),
                    'amount' => $schema->number()->min(0.01)->description('Total advance amount received in INR, inclusive of GST (minimum 0.01).')->required(),
                    'gst_rate_id' => $schema->integer()->min(1)->description('Optional GST rate ID applied to the receipt voucher (or use gst_percentage).'),
                    'gst_percentage' => $schema->number()->min(0)->max(100)->description('Optional GST percentage applied to the receipt voucher, e.g. 5 or 12 (used when gst_rate_id is omitted).'),
                    'room_ids' => $schema->array()
                        ->items($schema->integer()->min(1))
                        ->min(1)
                        ->description('Array of room IDs associated with this booking (provide either room_ids or room_numbers).'),
                    'room_numbers' => $schema->array()
                        ->items($schema->string()->max(50))
                        ->min(1)
                        ->description('Array of room numbers such as ["101", "102"] (provide either room_numbers or room_ids).'),
                    'date' => $schema->string()->description('Date advance was received in YYYY-MM-DD format (defaults to today).'),
                    'booking_date' => $schema->string()->description('Optional check-in / booking date in YYYY-MM-DD format.'),
                    'check_out_date' => $schema->string()->description('Optional check-out date in YYYY-MM-DD format (used by the Room Availability Calendar).'),
                    'guest_phone' => $schema->string()->max(30)->description('Optional guest phone number for WhatsApp sharing.'),
                    'source' => $schema->string()->max(40)->description('Optional booking source/channel (e.g. Direct, Walk-in, Booking.com, MakeMyTrip, Agoda, Goibibo, Agent / Driver, Other).'),
                    'notes' => $schema->string()->max(1000)->description('Optional booking notes or reference.'),
                    'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
                    'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(20)
                ->description('Array of 1 to 20 booking advances to record atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $rawAdvances = $request->get('advances');
        if (is_array($rawAdvances)) {
            $today = date('Y-m-d');
            $normalized = array_map(
                fn ($item) => is_array($item) && empty($item['date']) ? [...$item, 'date' => $today] : $item,
                $rawAdvances,
            );
            $request->merge(['advances' => $normalized]);
        }

        $validated = $request->validate([
            'advances' => ['required', 'array', 'min:1', 'max:20'],
            'advances.*.customer_name' => ['nullable', 'string', 'max:255'],
            'advances.*.client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'advances.*.amount' => ['required', 'numeric', 'min:0.01'],
            'advances.*.gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id'],
            'advances.*.gst_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'advances.*.room_ids' => ['nullable', 'array', 'min:1'],
            'advances.*.room_ids.*' => ['integer', 'exists:rooms,id'],
            'advances.*.room_numbers' => ['nullable', 'array', 'min:1'],
            'advances.*.room_numbers.*' => ['string', 'max:50'],
            'advances.*.date' => ['required', 'date_format:Y-m-d'],
            'advances.*.booking_date' => ['nullable', 'date_format:Y-m-d'],
            'advances.*.check_out_date' => ['nullable', 'date_format:Y-m-d'],
            'advances.*.guest_phone' => ['nullable', 'string', 'max:30'],
            'advances.*.source' => ['nullable', 'string', 'max:40'],
            'advances.*.notes' => ['nullable', 'string', 'max:1000'],
            'advances.*.payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'advances.*.payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        $resolvedAdvances = [];
        try {
            foreach (array_values($validated['advances']) as $index => $item) {
                $position = $index + 1;
                try {
                    if (empty($item['client_id']) && trim((string) ($item['customer_name'] ?? '')) === '') {
                        throw new InvalidArgumentException('Specify either client_id or customer_name.');
                    }

                    if (!empty($item['booking_date']) && !empty($item['check_out_date']) && $item['check_out_date'] < $item['booking_date']) {
                        throw new InvalidArgumentException('check_out_date must be on or after booking_date.');
                    }

                    $resolvedRoomIds = array_map('intval', $item['room_ids'] ?? []);
                    foreach ($item['room_numbers'] ?? [] as $roomNumber) {
                        $resolvedRoomIds[] = $this->resolveRoom(null, $roomNumber)->id;
                    }
                    $resolvedRoomIds = array_values(array_unique($resolvedRoomIds));

                    if ($resolvedRoomIds === []) {
                        throw new InvalidArgumentException('Specify at least one room via room_ids or room_numbers.');
                    }

                    $item['room_ids'] = $resolvedRoomIds;

                    $item['payment_method_id'] = $this->resolveAccountId(
                        isset($item['payment_method_id']) ? (int) $item['payment_method_id'] : null,
                        $item['payment_method'] ?? null,
                    );

                    if (!empty($item['gst_rate_id']) || isset($item['gst_percentage'])) {
                        $item['gst_rate_id'] = $this->resolveGstRate(
                            isset($item['gst_rate_id']) ? (int) $item['gst_rate_id'] : null,
                            isset($item['gst_percentage']) ? (float) $item['gst_percentage'] : null,
                        )->id;
                    }
                } catch (InvalidArgumentException|ModelNotFoundException $e) {
                    $errorMsg = "Advance #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.create_advances', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }

                $resolvedAdvances[] = $item;
            }

            $createdAdvances = $advanceService->createAdvancesBatch($resolvedAdvances);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_advances', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $totalAmount = 0.0;
        $serialized = array_map(function ($advance) use (&$totalAmount): array {
            $totalAmount += (float) $advance->amount;

            return $this->serializeAdvance($advance);
        }, $createdAdvances);

        $count = count($serialized);

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_advances',
            "Recorded {$count} " . ($count === 1 ? 'advance' : 'advances') . ' (Total: ₹' . number_format($totalAmount, 2) . ') via MCP.',
            null,
            null,
            null,
            [
                'count' => $count,
                'total_amount' => round($totalAmount, 2),
                'advance_ids' => array_column($serialized, 'id'),
                'receipt_numbers' => array_column($serialized, 'receipt_number'),
            ],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "{$count} " . ($count === 1 ? 'advance' : 'advances') . ' recorded successfully (Total: ₹' . number_format($totalAmount, 2) . ').',
            'count' => $count,
            'total_amount' => round($totalAmount, 2),
            'advances' => $serialized,
        ]);
    }
}
