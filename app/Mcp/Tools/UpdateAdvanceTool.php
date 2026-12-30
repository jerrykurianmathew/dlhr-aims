<?php

namespace App\Mcp\Tools;

use App\Models\Advance;
use App\Models\EventLog;
use App\Services\AdvanceService;
use App\Services\ZohoBooksService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class UpdateAdvanceTool extends AimsTool
{
    protected string $name = 'update_advance';

    protected string $title = 'Update Advance';

    protected string $description = 'Update an existing booking advance (partial updates supported). Pass advance_id or receipt_number plus ONLY the fields to change (e.g. booking_date, check_out_date, amount, customer_name, guest_phone, source, notes, room_numbers/room_ids, payment_method, or gst_percentage). Omitted fields and rooms are preserved untouched. Unapplied synced advances auto-update in Zoho Books when auto-sync is enabled. For updating multiple advances at once, use update_advances instead.';

    /**
     * @var array<int, string>
     */
    private const UPDATABLE_KEYS = [
        'customer_name',
        'client_id',
        'amount',
        'date',
        'booking_date',
        'check_out_date',
        'guest_phone',
        'source',
        'notes',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'advance_id' => $schema->integer()->min(1)->description('Numeric database ID of the advance to update (provide either advance_id or receipt_number).'),
            'receipt_number' => $schema->string()->max(100)->description('Receipt voucher number such as "RV-2612-0088" (provide either receipt_number or advance_id).'),
            'customer_name' => $schema->string()->max(255)->description('Optional updated guest or customer name.'),
            'client_id' => $schema->integer()->min(1)->description('Optional registered Client ID (or null to switch to walk-in).'),
            'amount' => $schema->number()->min(0.01)->description('Optional updated GST-inclusive advance amount in INR (minimum 0.01). Blocked on consumed advances.'),
            'gst_rate_id' => $schema->integer()->min(1)->description('Optional updated GST rate ID (or use gst_percentage). Blocked on consumed advances.'),
            'gst_percentage' => $schema->number()->min(0)->max(100)->description('Optional updated GST percentage such as 0, 5, 12, or 18. Blocked on consumed advances.'),
            'room_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->min(1)
                ->description('Optional replacement list of room IDs. Omit to preserve existing linked rooms.'),
            'room_numbers' => $schema->array()
                ->items($schema->string()->max(50))
                ->min(1)
                ->description('Optional replacement list of room numbers such as ["101", "102"]. Omit to preserve existing linked rooms.'),
            'date' => $schema->string()->description('Optional updated receipt date in YYYY-MM-DD format.'),
            'booking_date' => $schema->string()->description('Optional updated check-in / booking date in YYYY-MM-DD format.'),
            'check_out_date' => $schema->string()->description('Optional updated check-out date in YYYY-MM-DD format.'),
            'guest_phone' => $schema->string()->max(30)->description('Optional updated guest phone number.'),
            'source' => $schema->string()->max(40)->description('Optional updated booking source/channel.'),
            'notes' => $schema->string()->max(1000)->description('Optional updated booking notes or reference.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional updated account ID (or use payment_method).'),
            'payment_method' => $schema->string()->max(255)->description('Optional updated payment account name such as "Cash", "UPI", or "Bank".'),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'advance_id' => ['nullable', 'integer', 'min:1', 'required_without:receipt_number'],
            'receipt_number' => ['nullable', 'string', 'max:100', 'required_without:advance_id'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'client_id' => ['sometimes', 'nullable', 'integer', 'exists:clients,id'],
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'gst_rate_id' => ['sometimes', 'nullable', 'integer', 'exists:gst_rates,id'],
            'gst_percentage' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'room_ids' => ['sometimes', 'array', 'min:1'],
            'room_ids.*' => ['integer', 'exists:rooms,id'],
            'room_numbers' => ['sometimes', 'array', 'min:1'],
            'room_numbers.*' => ['string', 'max:50'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'booking_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'check_out_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'guest_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'source' => ['sometimes', 'nullable', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $advance = !empty($validated['advance_id'])
            ? Advance::find((int) $validated['advance_id'])
            : Advance::where('receipt_number', trim((string) $validated['receipt_number']))->first();

        if (!$advance) {
            return Response::error('Advance not found.');
        }

        $updatePayload = [];
        foreach (self::UPDATABLE_KEYS as $key) {
            if (array_key_exists($key, $validated)) {
                $updatePayload[$key] = $validated[$key];
            }
        }

        try {
            if (array_key_exists('room_ids', $validated) || array_key_exists('room_numbers', $validated)) {
                $resolvedRoomIds = array_map('intval', $validated['room_ids'] ?? []);
                foreach ($validated['room_numbers'] ?? [] as $roomNumber) {
                    $resolvedRoomIds[] = $this->resolveRoom(null, $roomNumber)->id;
                }
                $resolvedRoomIds = array_values(array_unique($resolvedRoomIds));

                if ($resolvedRoomIds === []) {
                    throw new InvalidArgumentException('Specify at least one room via room_ids or room_numbers.');
                }

                $updatePayload['room_ids'] = $resolvedRoomIds;
            }

            if (array_key_exists('payment_method_id', $validated) || array_key_exists('payment_method', $validated)) {
                $updatePayload['payment_method_id'] = $this->resolveAccountId(
                    isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                    $validated['payment_method'] ?? null,
                );
            }

            if (array_key_exists('gst_rate_id', $validated) || array_key_exists('gst_percentage', $validated)) {
                if (
                    (!isset($validated['gst_rate_id']) || $validated['gst_rate_id'] === null)
                    && (!isset($validated['gst_percentage']) || $validated['gst_percentage'] === null)
                ) {
                    $updatePayload['gst_rate_id'] = null;
                } else {
                    $updatePayload['gst_rate_id'] = $this->resolveGstRate(
                        isset($validated['gst_rate_id']) ? (int) $validated['gst_rate_id'] : null,
                        isset($validated['gst_percentage']) ? (float) $validated['gst_percentage'] : null,
                    )->id;
                }
            }

            if ($updatePayload === []) {
                return Response::error('Provide at least one field to update (e.g. booking_date, check_out_date, amount, room_numbers, payment_method, or notes).');
            }

            $updated = $advanceService->updateAdvance($advance, $updatePayload);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_advance', $e->getMessage(), 'advance', $advance->id, $advance->receipt_number ?: "Advance #{$advance->id}", null, $user->id);

            return Response::error($e->getMessage());
        }

        $updatedFields = array_keys($updatePayload);
        $label = $updated->receipt_number ?: "Advance #{$updated->id}";

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_advance',
            "Updated {$label} (" . implode(', ', $updatedFields) . ') via MCP.',
            'advance',
            $updated->id,
            "{$label} ({$updated->customer_name})",
            [
                'updated_fields' => $updatedFields,
                'amount' => round((float) $updated->amount, 2),
            ],
            $user->id
        );

        $message = "Advance {$label} updated successfully.";
        if (!empty($updated->zoho_payment_id)) {
            $isConsumedOrApplied = $updated->is_consumed
                || ($updated->status ?? 'active') === 'consumed'
                || !empty($updated->zoho_applied_at);
            if ($isConsumedOrApplied) {
                $message .= " Note: Advance is already consumed/applied in Zoho Books (ID: {$updated->zoho_payment_id}); only local metadata was updated.";
            } elseif (!empty($updated->zoho_sync_error)) {
                $message .= " Warning: Zoho Books update failed ({$updated->zoho_sync_error}).";
            } elseif ($zohoBooksService->isAutoSyncEnabled()) {
                $message .= " Also updated in Zoho Books (ID: {$updated->zoho_payment_id}).";
            } else {
                $message .= " Note: Zoho auto-sync is disabled; Zoho payment {$updated->zoho_payment_id} was not updated automatically.";
            }
        }

        return $this->jsonResponse([
            'message' => $message,
            'updated_fields' => $updatedFields,
            'advance' => $this->serializeAdvance($updated),
        ]);
    }
}
