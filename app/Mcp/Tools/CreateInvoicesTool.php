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
class CreateInvoicesTool extends AimsTool
{
    protected string $name = 'create_invoices';

    protected string $title = 'Create Invoices (Batch)';

    protected string $description = 'Create 1 to 20 GST invoices atomically in a single call (each accepting room_number/gst_percentage or IDs, optional discounts, advances, and optional initial/split payments with payment_date defaulting to invoice_date). Preferred whenever creating multiple invoices at once.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoices' => $schema->array()
                ->items($schema->object([
                    'client_id' => $schema->integer()->min(1)->description('Existing client ID from search_clients or get_reference_data. Provide either client_id or client_name.'),
                    'client_name' => $schema->string()->max(255)->description('One-time guest/client name if not selecting an existing client_id.'),
                    'invoice_date' => $schema->string()->description('Invoice date in YYYY-MM-DD format (defaults to today).'),
                    'check_in_date' => $schema->string()->description('Optional check-in date (YYYY-MM-DD).'),
                    'check_out_date' => $schema->string()->description('Optional check-out date (YYYY-MM-DD, on or after check_in_date).'),
                    'source' => $schema->string()->max(40)->description('Optional booking source/channel (e.g. Direct, Walk-in, Booking.com, MakeMyTrip, Agoda). Defaults to the linked advance source or Direct.'),
                    'customer_notes' => $schema->string()->max(2000)->description('Optional notes or terms for the customer.'),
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
                        ->description('One or more room line items.')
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
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(20)
                ->description('Array of 1 to 20 invoices to create atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $rawInvoices = $request->get('invoices');
        if (is_array($rawInvoices)) {
            $today = date('Y-m-d');
            $normalized = array_map(
                fn ($inv) => is_array($inv) && empty($inv['invoice_date']) ? [...$inv, 'invoice_date' => $today] : $inv,
                $rawInvoices,
            );
            $request->merge(['invoices' => $normalized]);
        }

        $validated = $request->validate([
            'invoices' => ['required', 'array', 'min:1', 'max:20'],
            'invoices.*.invoice_date' => ['required', 'date_format:Y-m-d'],
            'invoices.*.check_in_date' => ['nullable', 'date_format:Y-m-d'],
            'invoices.*.check_out_date' => ['nullable', 'date_format:Y-m-d'],
            'invoices.*.client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'invoices.*.client_name' => ['nullable', 'string', 'max:255'],
            'invoices.*.source' => ['nullable', 'string', 'max:40'],
            'invoices.*.customer_notes' => ['nullable', 'string', 'max:2000'],
            'invoices.*.items' => ['required', 'array', 'min:1'],
            'invoices.*.items.*.room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'invoices.*.items.*.room_number' => ['nullable', 'string', 'max:50'],
            'invoices.*.items.*.nights' => ['required', 'integer', 'min:1'],
            'invoices.*.items.*.base_rate' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.items.*.gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id'],
            'invoices.*.items.*.gst_percentage' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.items.*.discount_type' => ['nullable', 'in:percentage,fixed'],
            'invoices.*.items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.adjustment' => ['nullable', 'numeric'],
            'invoices.*.applied_advance_ids' => ['nullable', 'array'],
            'invoices.*.applied_advance_ids.*' => ['integer', 'exists:advances,id'],
            'invoices.*.payment_amount' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'invoices.*.payment_method' => ['nullable', 'string', 'max:255'],
            'invoices.*.payment_date' => ['nullable', 'date_format:Y-m-d'],
            'invoices.*.split_payment_amount' => ['nullable', 'numeric', 'min:0'],
            'invoices.*.split_payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'invoices.*.split_payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        $resolvedInvoices = [];
        try {
            foreach (array_values($validated['invoices']) as $index => $inv) {
                $position = $index + 1;
                try {
                    if (empty($inv['client_id']) && trim((string) ($inv['client_name'] ?? '')) === '') {
                        throw new InvalidArgumentException('Specify either client_id or client_name.');
                    }

                    if (!empty($inv['check_in_date']) && !empty($inv['check_out_date']) && $inv['check_out_date'] < $inv['check_in_date']) {
                        throw new InvalidArgumentException('check_out_date must be on or after check_in_date.');
                    }

                    $inv['items'] = array_map(function (array $item): array {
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
                    }, $inv['items']);

                    $inv['payment_method_id'] = $this->resolveAccountId(
                        isset($inv['payment_method_id']) ? (int) $inv['payment_method_id'] : null,
                        $inv['payment_method'] ?? null,
                    );
                    $inv['split_payment_method_id'] = $this->resolveAccountId(
                        isset($inv['split_payment_method_id']) ? (int) $inv['split_payment_method_id'] : null,
                        $inv['split_payment_method'] ?? null,
                    );
                } catch (InvalidArgumentException|ModelNotFoundException $e) {
                    $errorMsg = "Invoice #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.create_invoices', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }

                $resolvedInvoices[] = $inv;
            }

            $createdInvoices = $invoiceService->createInvoicesBatch($resolvedInvoices);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_invoices', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $totalAmount = 0.0;
        $serialized = array_map(function ($invoice) use (&$totalAmount): array {
            $totalAmount += (float) $invoice->total_amount;

            return $this->serializeInvoice($invoice, true);
        }, $createdInvoices);

        $count = count($serialized);

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_invoices',
            "Created {$count} " . ($count === 1 ? 'invoice' : 'invoices') . ' (Total: ₹' . number_format($totalAmount, 2) . ') via MCP.',
            null,
            null,
            null,
            [
                'count' => $count,
                'total_amount' => round($totalAmount, 2),
                'invoice_numbers' => array_column($serialized, 'invoice_number'),
            ],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "{$count} " . ($count === 1 ? 'invoice' : 'invoices') . ' created successfully (Total: ₹' . number_format($totalAmount, 2) . ').',
            'count' => $count,
            'total_amount' => round($totalAmount, 2),
            'invoices' => $serialized,
        ]);
    }
}
