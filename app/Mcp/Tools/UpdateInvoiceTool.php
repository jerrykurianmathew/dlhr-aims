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
class UpdateInvoiceTool extends AimsTool
{
    protected string $name = 'update_invoice';

    protected string $title = 'Update Invoice';

    protected string $description = 'Update an existing GST invoice (partial updates supported). Pass invoice_id or invoice_number plus ONLY the fields to change (e.g. adjustment, customer_notes, dates, items, applied_advance_ids, or payment details). Omitted fields, line items, payments, and applied advances are preserved untouched. For updating multiple invoices at once, use update_invoices instead.';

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
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'integer', 'min:1', 'required_without:invoice_number'],
            'invoice_number' => ['nullable', 'string', 'max:100', 'required_without:invoice_id'],
            'client_id' => ['sometimes', 'nullable', 'integer', 'exists:clients,id'],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'check_in_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'check_out_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'customer_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'source' => ['sometimes', 'nullable', 'string', 'max:40'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.room_id' => ['nullable', 'integer', 'exists:rooms,id', 'required_without:items.*.room_number'],
            'items.*.room_number' => ['nullable', 'string', 'max:50', 'required_without:items.*.room_id'],
            'items.*.nights' => ['required', 'integer', 'min:1'],
            'items.*.base_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id', 'required_without:items.*.gst_percentage'],
            'items.*.gst_percentage' => ['nullable', 'numeric', 'min:0', 'required_without:items.*.gst_rate_id'],
            'items.*.discount_type' => ['nullable', 'in:percentage,fixed'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'adjustment' => ['sometimes', 'nullable', 'numeric'],
            'advance_paid' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'applied_advance_ids' => ['sometimes', 'array'],
            'applied_advance_ids.*' => ['integer', 'exists:advances,id'],
            'payment_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payment_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'split_payment_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'split_payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'split_payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $invoice = !empty($validated['invoice_id'])
            ? Invoice::find((int) $validated['invoice_id'])
            : Invoice::where('invoice_number', trim((string) $validated['invoice_number']))->first();

        if (!$invoice) {
            return Response::error('Invoice not found.');
        }

        $updatePayload = [];
        foreach (self::UPDATABLE_KEYS as $key) {
            if (array_key_exists($key, $validated)) {
                $updatePayload[$key] = $validated[$key];
            }
        }

        try {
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

            if (array_key_exists('payment_method_id', $validated) || array_key_exists('payment_method', $validated)) {
                $updatePayload['payment_method_id'] = $this->resolveAccountId(
                    isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                    $validated['payment_method'] ?? null,
                );
            }

            if (array_key_exists('split_payment_method_id', $validated) || array_key_exists('split_payment_method', $validated)) {
                $updatePayload['split_payment_method_id'] = $this->resolveAccountId(
                    isset($validated['split_payment_method_id']) ? (int) $validated['split_payment_method_id'] : null,
                    $validated['split_payment_method'] ?? null,
                );
            }

            if ($updatePayload === []) {
                return Response::error('Provide at least one field to update (e.g. adjustment, customer_notes, dates, items, or payment details).');
            }

            $updated = $invoiceService->updateInvoice($invoice, $updatePayload);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_invoice', $e->getMessage(), 'invoice', $invoice->id, $invoice->invoice_number, null, $user->id);

            return Response::error($e->getMessage());
        }

        $updatedFields = array_keys($updatePayload);

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_invoice',
            "Updated invoice {$updated->invoice_number} (" . implode(', ', $updatedFields) . ') via MCP.',
            'invoice',
            $updated->id,
            $updated->invoice_number,
            [
                'updated_fields' => $updatedFields,
                'total_amount' => round((float) $updated->total_amount, 2),
                'balance_due' => round((float) $updated->balance_due, 2),
            ],
            $user->id
        );

        $message = "Invoice {$updated->invoice_number} updated successfully.";
        if (!empty($updated->zoho_invoice_id)) {
            if (!empty($updated->zoho_sync_error)) {
                $message .= " Warning: Zoho Books update failed ({$updated->zoho_sync_error}).";
            } elseif ($zohoBooksService->isAutoSyncEnabled()) {
                $message .= " Also updated in Zoho Books (ID: {$updated->zoho_invoice_id}).";
            } else {
                $message .= " Note: Zoho auto-sync is disabled; Zoho invoice {$updated->zoho_invoice_id} was not updated automatically.";
            }
        }

        return $this->jsonResponse([
            'message' => $message,
            'updated_fields' => $updatedFields,
            'invoice' => $this->serializeInvoice($updated, true),
        ]);
    }
}
