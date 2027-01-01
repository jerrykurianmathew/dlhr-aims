<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Services\InvoiceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateInvoiceTool extends AimsTool
{
    protected string $name = 'create_invoice';

    protected string $title = 'Create Invoice';

    protected string $description = 'Create a new GST invoice with one or more room line items (accepting room_number/gst_percentage or IDs), optional discounts, optional applied advances, and optional initial/split payments with payment_date (defaults to invoice_date). For creating multiple invoices at once, use create_invoices instead.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'client_id' => $schema->integer()->min(1)->description('Existing client ID from search_clients or get_reference_data. Provide either client_id or client_name.'),
            'client_name' => $schema->string()->max(255)->description('One-time guest/client name if not selecting an existing client_id.'),
            'invoice_date' => $schema->string()->description('Invoice date in YYYY-MM-DD format (defaults to today).'),
            'check_in_date' => $schema->string()->description('Optional check-in date (YYYY-MM-DD).'),
            'check_out_date' => $schema->string()->description('Optional check-out date (YYYY-MM-DD, on or after check_in_date).'),
            'customer_notes' => $schema->string()->max(2000)->description('Optional notes or terms for the customer.'),
            'source' => $schema->string()->max(40)->description('Optional booking source/channel (e.g. Direct, Walk-in, Booking.com, MakeMyTrip, Agoda, Goibibo, Agent / Driver, Other).'),
            'items' => $schema->array()
                ->items($schema->object([
                    'item_type' => $schema->string()->enum(['room', 'addon'])->description('Line item type: "room" (default) or "addon" for non-room extras (Extra Bed, Campfire, Food, etc.).'),
                    'room_id' => $schema->integer()->min(1)->description('Room ID (for room items; provide room_id or room_number).'),
                    'room_number' => $schema->string()->max(50)->description('Room number such as "102" or "Room 102" (for room items).'),
                    'description' => $schema->string()->max(255)->description('Charge description for addon items (e.g. "Extra Bed", "Campfire", "Breakfast").'),
                    'sac_code' => $schema->string()->max(20)->description('Optional HSN/SAC code (defaults to 996311; use 996331 for food, 996412 for transport).'),
                    'nights' => $schema->integer()->min(1)->description('Number of nights (or quantity for addon items, minimum 1).')->required(),
                    'base_rate' => $schema->number()->min(0)->description('Per-night rate (or unit price for addon items) in INR. Omit on room items to use default base_rate.'),
                    'gst_rate_id' => $schema->integer()->min(1)->description('GST rate ID (provide either gst_rate_id or gst_percentage).'),
                    'gst_percentage' => $schema->number()->min(0)->description('GST percentage such as 0, 5, 12, or 18 (provide either gst_percentage or gst_rate_id).'),
                    'discount_type' => $schema->string()->enum(['percentage', 'fixed'])->description('Optional discount type: percentage or fixed.'),
                    'discount_value' => $schema->number()->min(0)->description('Optional discount amount or percentage value.'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->description('One or more room or add-on line items.')
                ->required(),
            'adjustment' => $schema->number()->description('Optional signed rounding/adjustment amount in INR.'),
            'applied_advance_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->description('Optional unconsumed advance IDs to apply to this invoice.'),
            'payment_amount' => $schema->number()->min(0)->description('Optional initial payment amount received in INR.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID for the initial payment (or use payment_method).'),
            'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank" for the initial payment.'),
            'payment_date' => $schema->string()->description('Optional payment date (YYYY-MM-DD) for the initial/split payment. Defaults to invoice_date.'),
            'split_payment_amount' => $schema->number()->min(0)->description('Optional second split payment amount in INR.'),
            'split_payment_method_id' => $schema->integer()->min(1)->description('Optional account ID for the split payment (or use split_payment_method).'),
            'split_payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank" for the split payment.'),
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $payload = $request->all();
        if (empty($payload['invoice_date'])) {
            $payload['invoice_date'] = date('Y-m-d');
            $request->merge(['invoice_date' => $payload['invoice_date']]);
        }

        $validated = $request->validate([
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'check_in_date' => ['nullable', 'date_format:Y-m-d'],
            'check_out_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:check_in_date'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id', 'required_without:client_name'],
            'client_name' => ['nullable', 'string', 'max:255', 'required_without:client_id'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['nullable', 'in:room,addon'],
            'items.*.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'items.*.room_number' => ['nullable', 'string', 'max:50'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.sac_code' => ['nullable', 'string', 'max:20'],
            'items.*.nights' => ['required', 'integer', 'min:1'],
            'items.*.base_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id', 'required_without:items.*.gst_percentage'],
            'items.*.gst_percentage' => ['nullable', 'numeric', 'min:0', 'required_without:items.*.gst_rate_id'],
            'items.*.discount_type' => ['nullable', 'in:percentage,fixed'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'adjustment' => ['nullable', 'numeric'],
            'applied_advance_ids' => ['nullable', 'array'],
            'applied_advance_ids.*' => ['integer', 'exists:advances,id'],
            'payment_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
            'split_payment_amount' => ['nullable', 'numeric', 'min:0'],
            'split_payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'split_payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $validated['items'] = $this->resolveLineItems($validated['items']);

            $validated['payment_method_id'] = $this->resolveAccountId(
                isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                $validated['payment_method'] ?? null,
            );
            $validated['split_payment_method_id'] = $this->resolveAccountId(
                isset($validated['split_payment_method_id']) ? (int) $validated['split_payment_method_id'] : null,
                $validated['split_payment_method'] ?? null,
            );

            $invoice = $invoiceService->createInvoice($validated);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_invoice', $e->getMessage(), 'invoice', null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_invoice',
            "Created invoice {$invoice->invoice_number} (₹" . number_format((float) $invoice->total_amount, 2) . ') via MCP.',
            'invoice',
            $invoice->id,
            $invoice->invoice_number,
            ['total_amount' => round((float) $invoice->total_amount, 2)],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Invoice {$invoice->invoice_number} created successfully.",
            'invoice' => $this->serializeInvoice($invoice, true),
        ]);
    }
}
