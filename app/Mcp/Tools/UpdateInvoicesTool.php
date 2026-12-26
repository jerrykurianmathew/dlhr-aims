<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Models\Invoice;
use App\Services\InvoiceService;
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
class UpdateInvoicesTool extends AimsTool
{
    protected string $name = 'update_invoices';

    protected string $title = 'Update Invoices (Batch)';

    protected string $description = 'Update 1 to 20 existing GST invoices atomically in a single call. Each entry supports partial updates (pass invoice_id or invoice_number plus only the fields to change, e.g. adjustment) without touching omitted line items, payments, or advances. Preferred whenever updating multiple invoices at once.';

    /**
     * @var array<int, string>
     */
    private const UPDATABLE_KEYS = [
        'client_id',
        'client_name',
        'invoice_date',
        'check_in_date',
        'check_out_date',
        'customer_notes',
        'source',
        'items',
        'adjustment',
        'advance_paid',
        'applied_advance_ids',
        'payment_amount',
        'payment_date',
        'split_payment_amount',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoices' => $schema->array()
                ->items($schema->object([
                    'invoice_id' => $schema->integer()->min(1)->description('Numeric database ID of the invoice to update (provide either invoice_id or invoice_number).'),
                    'invoice_number' => $schema->string()->max(100)->description('Invoice number such as INV-2612-0001 (provide either invoice_id or invoice_number).'),
                    'client_id' => $schema->integer()->min(1)->description('Optional existing client ID to reassign the invoice to.'),
                    'client_name' => $schema->string()->max(255)->description('Optional one-time guest/client name.'),
                    'invoice_date' => $schema->string()->description('Optional invoice date in YYYY-MM-DD format.'),
                    'check_in_date' => $schema->string()->description('Optional check-in date (YYYY-MM-DD).'),
                    'check_out_date' => $schema->string()->description('Optional check-out date (YYYY-MM-DD, on or after check_in_date).'),
                    'customer_notes' => $schema->string()->max(2000)->description('Optional notes or terms for the customer.'),
                    'source' => $schema->string()->max(40)->description('Optional booking source/channel.'),
                    'items' => $schema->array()
                        ->items($schema->object([
                            'room_id' => $schema->integer()->min(1)->description('Room ID (provide either room_id or room_number).'),
                            'room_number' => $schema->string()->max(50)->description('Room number such as "102" or "Room 102" (provide either room_number or room_id).'),
                            'nights' => $schema->integer()->min(1)->description('Number of nights (minimum 1).')->required(),
                            'base_rate' => $schema->number()->min(0)->description('Per-night rate in INR. Omit to use the room default base_rate.'),
                            'gst_rate_id' => $schema->integer()->min(1)->description('GST rate ID (provide either gst_rate_id or gst_percentage).'),
                            'gst_percentage' => $schema->number()->min(0)->description('GST percentage such as 0, 5, 12, or 18 (provide either gst_percentage or gst_rate_id).'),
                            'discount_type' => $schema->string()->enum(['percentage', 'fixed'])->description('Optional discount type: percentage or fixed.'),
                            'discount_value' => $schema->number()->min(0)->description('Optional discount amount or percentage value.'),
                        ])->withoutAdditionalProperties())
                        ->min(1)
                        ->description('Optional replacement list of room line items. Omit to preserve existing line items.'),
                    'adjustment' => $schema->number()->description('Optional signed rounding/adjustment amount in INR.'),
                    'advance_paid' => $schema->number()->min(0)->description('Optional explicit advance paid amount in INR.'),
                    'applied_advance_ids' => $schema->array()
                        ->items($schema->integer()->min(1))
                        ->description('Optional full list of advance IDs to apply to this invoice. Omit to preserve existing linked advances.'),
                    'payment_amount' => $schema->number()->min(0)->description('Optional initial payment amount in INR.'),
                    'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID for the initial payment (or use payment_method).'),
                    'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
                    'payment_date' => $schema->string()->description('Optional payment date (YYYY-MM-DD) for the initial/split payment.'),
                    'split_payment_amount' => $schema->number()->min(0)->description('Optional second split payment amount in INR.'),
                    'split_payment_method_id' => $schema->integer()->min(1)->description('Optional account ID for the split payment (or use split_payment_method).'),
                    'split_payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(20)
                ->description('Array of 1 to 20 partial invoice updates to apply atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'invoices' => ['required', 'array', 'min:1', 'max:20'],
            'invoices.*.invoice_id' => ['nullable', 'integer', 'min:1'],
            'invoices.*.invoice_number' => ['nullable', 'string', 'max:100'],
            'invoices.*.client_id' => ['sometimes', 'nullable', 'integer', 'exists:clients,id'],
            'invoices.*.client_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoices.*.invoice_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'invoices.*.check_in_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'invoices.*.check_out_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'invoices.*.customer_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'invoices.*.source' => ['sometimes', 'nullable', 'string', 'max:40'],
            'invoices.*.items' => ['sometimes', 'array', 'min:1'],
            'invoices.*.items.*.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'invoices.*.items.*.room_number' => ['nullable', 'string', 'max:50'],
            'invoices.*.items.*.nights' => ['required', 'integer', 'min:1'],
            'invoices.*.items.*.base_rate' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.items.*.gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id'],
            'invoices.*.items.*.gst_percentage' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.items.*.discount_type' => ['nullable', 'in:percentage,fixed'],
            'invoices.*.items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.adjustment' => ['sometimes', 'nullable', 'numeric'],
            'invoices.*.advance_paid' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'invoices.*.applied_advance_ids' => ['sometimes', 'array'],
            'invoices.*.applied_advance_ids.*' => ['integer', 'exists:advances,id'],
            'invoices.*.payment_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'invoices.*.payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'invoices.*.payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoices.*.payment_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'invoices.*.split_payment_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'invoices.*.split_payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'invoices.*.split_payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $resolvedUpdates = [];
        try {
            foreach (array_values($validated['invoices']) as $index => $inv) {
                $position = $index + 1;
                try {
                    $invoiceId = isset($inv['invoice_id']) ? (int) $inv['invoice_id'] : null;
                    $invoiceNumber = trim((string) ($inv['invoice_number'] ?? ''));

                    if ($invoiceId === null && $invoiceNumber === '') {
                        throw new InvalidArgumentException('Specify either invoice_id or invoice_number.');
                    }

                    $invoice = $invoiceId !== null
                        ? Invoice::find($invoiceId)
                        : Invoice::where('invoice_number', $invoiceNumber)->first();

                    if (!$invoice) {
                        $lookupLabel = $invoiceId !== null ? "ID {$invoiceId}" : "'{$invoiceNumber}'";
                        throw new InvalidArgumentException("Invoice {$lookupLabel} not found.");
                    }

                    $updatePayload = [];
                    foreach (self::UPDATABLE_KEYS as $key) {
                        if (array_key_exists($key, $inv)) {
                            $updatePayload[$key] = $inv[$key];
                        }
                    }

                    if (array_key_exists('items', $updatePayload)) {
                        $updatePayload['items'] = array_map(function (array $item): array {
                            $room = $this->resolveRoom(
                                isset($item['room_id']) ? (int) $item['room_id'] : null,
                                $item['room_number'] ?? null,
                            );
                            $gstRate = $this->resolveGstRate(
                                isset($item['gst_rate_id']) ? (int) $item['gst_rate_id'] : null,
                                isset($item['gst_percentage']) ? (float) $item['gst_percentage'] : null,
                            );

                            return [
                                ...$item,
                                'room_id' => $room->id,
                                'gst_rate_id' => $gstRate->id,
                            ];
                        }, $updatePayload['items']);
                    }

                    if (array_key_exists('payment_method_id', $inv) || array_key_exists('payment_method', $inv)) {
                        $updatePayload['payment_method_id'] = $this->resolveAccountId(
                            isset($inv['payment_method_id']) ? (int) $inv['payment_method_id'] : null,
                            $inv['payment_method'] ?? null,
                        );
                    }

                    if (array_key_exists('split_payment_method_id', $inv) || array_key_exists('split_payment_method', $inv)) {
                        $updatePayload['split_payment_method_id'] = $this->resolveAccountId(
                            isset($inv['split_payment_method_id']) ? (int) $inv['split_payment_method_id'] : null,
                            $inv['split_payment_method'] ?? null,
                        );
                    }

                    if ($updatePayload === []) {
                        throw new InvalidArgumentException('Provide at least one field to update.');
                    }

                    $resolvedUpdates[] = [
                        'invoice' => $invoice,
                        'data' => $updatePayload,
                    ];
                } catch (InvalidArgumentException|ModelNotFoundException $e) {
                    $errorMsg = "Invoice #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.update_invoices', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }
            }

            $updatedInvoices = $invoiceService->updateInvoicesBatch($resolvedUpdates);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_invoices', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $zohoAutoSyncEnabled = $zohoBooksService->isAutoSyncEnabled();
        $zohoUpdatedCount = 0;
        $zohoFailedCount = 0;
        $zohoSkippedCount = 0;
        $serialized = array_map(function (Invoice $invoice) use ($zohoAutoSyncEnabled, &$zohoUpdatedCount, &$zohoFailedCount, &$zohoSkippedCount): array {
            if (!empty($invoice->zoho_invoice_id)) {
                if (!empty($invoice->zoho_sync_error)) {
                    $zohoFailedCount++;
                } elseif ($zohoAutoSyncEnabled) {
                    $zohoUpdatedCount++;
                } else {
                    $zohoSkippedCount++;
                }
            }

            return $this->serializeInvoice($invoice, true);
        }, $updatedInvoices);

        $count = count($serialized);
        $zohoSyncSummary = [
            'auto_sync_enabled' => $zohoAutoSyncEnabled,
            'updated' => $zohoUpdatedCount,
            'failed' => $zohoFailedCount,
            'skipped' => $zohoSkippedCount,
        ];

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_invoices',
            "Updated {$count} " . ($count === 1 ? 'invoice' : 'invoices') . ' via MCP.',
            null,
            null,
            null,
            [
                'count' => $count,
                'invoice_numbers' => array_column($serialized, 'invoice_number'),
                'zoho_sync_summary' => $zohoSyncSummary,
            ],
            $user->id
        );

        $message = "{$count} " . ($count === 1 ? 'invoice' : 'invoices') . ' updated successfully.';
        $zohoParts = [];
        if ($zohoUpdatedCount > 0) {
            $zohoParts[] = "{$zohoUpdatedCount} also updated in Zoho Books";
        }
        if ($zohoFailedCount > 0) {
            $zohoParts[] = "{$zohoFailedCount} failed to update in Zoho Books";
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
            'invoices' => $serialized,
        ]);
    }
}
