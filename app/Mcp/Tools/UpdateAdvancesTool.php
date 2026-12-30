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
class UpdateAdvancesTool extends AimsTool
{
    protected string $name = 'update_advances';

    protected string $title = 'Update Advances (Batch)';

    protected string $description = 'Update 1 to 20 existing booking advances atomically in a single call. Each entry supports partial updates (pass advance_id or receipt_number plus only the fields to change) without touching omitted fields or rooms. Unapplied synced advances auto-update in Zoho Books when auto-sync is enabled. Preferred whenever updating multiple advances at once.';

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
            'advances' => $schema->array()
                ->items($schema->object([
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
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(20)
                ->description('Array of 1 to 20 partial advance updates to apply atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'advances' => ['required', 'array', 'min:1', 'max:20'],
            'advances.*.advance_id' => ['nullable', 'integer', 'min:1'],
            'advances.*.receipt_number' => ['nullable', 'string', 'max:100'],
            'advances.*.customer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'advances.*.client_id' => ['sometimes', 'nullable', 'integer', 'exists:clients,id'],
            'advances.*.amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'advances.*.gst_rate_id' => ['sometimes', 'nullable', 'integer', 'exists:gst_rates,id'],
            'advances.*.gst_percentage' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'advances.*.room_ids' => ['sometimes', 'array', 'min:1'],
            'advances.*.room_ids.*' => ['integer', 'exists:rooms,id'],
            'advances.*.room_numbers' => ['sometimes', 'array', 'min:1'],
            'advances.*.room_numbers.*' => ['string', 'max:50'],
            'advances.*.date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'advances.*.booking_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'advances.*.check_out_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'advances.*.guest_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'advances.*.source' => ['sometimes', 'nullable', 'string', 'max:40'],
            'advances.*.notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'advances.*.payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'advances.*.payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $resolvedUpdates = [];
        try {
            foreach (array_values($validated['advances']) as $index => $item) {
                $position = $index + 1;
                try {
                    $advanceId = isset($item['advance_id']) ? (int) $item['advance_id'] : null;
                    $receiptNumber = trim((string) ($item['receipt_number'] ?? ''));

                    if ($advanceId === null && $receiptNumber === '') {
                        throw new InvalidArgumentException('Specify either advance_id or receipt_number.');
                    }

                    $advance = $advanceId !== null
                        ? Advance::find($advanceId)
                        : Advance::where('receipt_number', $receiptNumber)->first();

                    if (!$advance) {
                        $lookupLabel = $advanceId !== null ? "ID {$advanceId}" : "'{$receiptNumber}'";
                        throw new InvalidArgumentException("Advance {$lookupLabel} not found.");
                    }

                    $updatePayload = [];
                    foreach (self::UPDATABLE_KEYS as $key) {
                        if (array_key_exists($key, $item)) {
                            $updatePayload[$key] = $item[$key];
                        }
                    }

                    if (array_key_exists('room_ids', $item) || array_key_exists('room_numbers', $item)) {
                        $resolvedRoomIds = array_map('intval', $item['room_ids'] ?? []);
                        foreach ($item['room_numbers'] ?? [] as $roomNumber) {
                            $resolvedRoomIds[] = $this->resolveRoom(null, $roomNumber)->id;
                        }
                        $resolvedRoomIds = array_values(array_unique($resolvedRoomIds));

                        if ($resolvedRoomIds === []) {
                            throw new InvalidArgumentException('Specify at least one room via room_ids or room_numbers.');
                        }

                        $updatePayload['room_ids'] = $resolvedRoomIds;
                    }

                    if (array_key_exists('payment_method_id', $item) || array_key_exists('payment_method', $item)) {
                        $updatePayload['payment_method_id'] = $this->resolveAccountId(
                            isset($item['payment_method_id']) ? (int) $item['payment_method_id'] : null,
                            $item['payment_method'] ?? null,
                        );
                    }

                    if (array_key_exists('gst_rate_id', $item) || array_key_exists('gst_percentage', $item)) {
                        if (
                            (!isset($item['gst_rate_id']) || $item['gst_rate_id'] === null)
                            && (!isset($item['gst_percentage']) || $item['gst_percentage'] === null)
                        ) {
                            $updatePayload['gst_rate_id'] = null;
                        } else {
                            $updatePayload['gst_rate_id'] = $this->resolveGstRate(
                                isset($item['gst_rate_id']) ? (int) $item['gst_rate_id'] : null,
                                isset($item['gst_percentage']) ? (float) $item['gst_percentage'] : null,
                            )->id;
                        }
                    }

                    if ($updatePayload === []) {
                        throw new InvalidArgumentException('Provide at least one field to update.');
                    }

                    $resolvedUpdates[] = [
                        'advance' => $advance,
                        'data' => $updatePayload,
                    ];
                } catch (InvalidArgumentException|ModelNotFoundException $e) {
                    $errorMsg = "Advance #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.update_advances', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }
            }

            $updatedAdvances = $advanceService->updateAdvancesBatch($resolvedUpdates);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_advances', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $zohoAutoSyncEnabled = $zohoBooksService->isAutoSyncEnabled();
        $zohoUpdatedCount = 0;
        $zohoFailedCount = 0;
        $zohoSkippedCount = 0;
        $zohoConsumedCount = 0;

        $serialized = array_map(function (Advance $advance) use (
            $zohoAutoSyncEnabled,
            &$zohoUpdatedCount,
            &$zohoFailedCount,
            &$zohoSkippedCount,
            &$zohoConsumedCount
        ): array {
            if (!empty($advance->zoho_payment_id)) {
                $isConsumedOrApplied = $advance->is_consumed
                    || ($advance->status ?? 'active') === 'consumed'
                    || !empty($advance->zoho_applied_at);
                if ($isConsumedOrApplied) {
                    $zohoConsumedCount++;
                } elseif (!empty($advance->zoho_sync_error)) {
                    $zohoFailedCount++;
                } elseif ($zohoAutoSyncEnabled) {
                    $zohoUpdatedCount++;
                } else {
                    $zohoSkippedCount++;
                }
            }

            return $this->serializeAdvance($advance);
        }, $updatedAdvances);

        $count = count($serialized);
        $zohoSyncSummary = [
            'auto_sync_enabled' => $zohoAutoSyncEnabled,
            'updated' => $zohoUpdatedCount,
            'failed' => $zohoFailedCount,
            'skipped' => $zohoSkippedCount,
            'consumed_local_only' => $zohoConsumedCount,
        ];

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_advances',
            "Updated {$count} " . ($count === 1 ? 'advance' : 'advances') . ' via MCP.',
            null,
            null,
            null,
            [
                'count' => $count,
                'advance_ids' => array_column($serialized, 'id'),
                'receipt_numbers' => array_column($serialized, 'receipt_number'),
                'zoho_sync_summary' => $zohoSyncSummary,
            ],
            $user->id
        );

        $message = "{$count} " . ($count === 1 ? 'advance' : 'advances') . ' updated successfully.';
        $zohoParts = [];
        if ($zohoUpdatedCount > 0) {
            $zohoParts[] = "{$zohoUpdatedCount} also updated in Zoho Books";
        }
        if ($zohoFailedCount > 0) {
            $zohoParts[] = "{$zohoFailedCount} failed to update in Zoho Books";
        }
        if ($zohoConsumedCount > 0) {
            $zohoParts[] = "{$zohoConsumedCount} already consumed/applied (local metadata only)";
        }
        if ($zohoSkippedCount > 0) {
            $zohoParts[] = "{$zohoSkippedCount} synced to Zoho Books (auto-sync disabled, not updated automatically)";
        }
        if ($zohoParts !== []) {
            $message .= ' Zoho Books: ' . implode(', ', $zohoParts) . '.';
        }

        return $this->jsonResponse([
            'message' => $message,
            'count' => $count,
            'zoho_sync_summary' => $zohoSyncSummary,
            'advances' => $serialized,
        ]);
    }
}
