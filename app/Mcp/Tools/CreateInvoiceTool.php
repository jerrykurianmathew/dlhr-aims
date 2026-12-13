<?php

namespace App\Mcp\Tools;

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

    protected string $description = 'Create a new GST invoice with one or more room line items, optional discounts, optional applied advances, and optional initial/split payments with payment_date (defaults to invoice_date).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'client_id' => $schema->integer()->min(1)->description('Existing client ID from search_clients. Provide either client_id or client_name.'),
            'client_name' => $schema->string()->max(255)->description('One-time guest/client name if not selecting an existing client_id.'),
            'invoice_date' => $schema->string()->description('Invoice date in YYYY-MM-DD format (defaults to today).'),
            'check_in_date' => $schema->string()->description('Optional check-in date (YYYY-MM-DD).'),
            'check_out_date' => $schema->string()->description('Optional check-out date (YYYY-MM-DD, on or after check_in_date).'),
            'customer_notes' => $schema->string()->max(2000)->description('Optional notes or terms for the customer.'),
            'items' => $schema->array()
                ->items($schema->object([
                    'room_id' => $schema->integer()->min(1)->description('Room ID from get_reference_data.')->required(),
                    'nights' => $schema->integer()->min(1)->description('Number of nights (minimum 1).')->required(),
                    'base_rate' => $schema->number()->min(0)->description('Per-night rate in INR. Omit to use the room default base_rate.'),
                    'gst_rate_id' => $schema->integer()->min(1)->description('GST rate ID from get_reference_data.')->required(),
                    'discount_type' => $schema->string()->enum(['percentage', 'fixed'])->description('Optional discount type: percentage or fixed.'),
                    'discount_value' => $schema->number()->min(0)->description('Optional discount amount or percentage value.'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->description('One or more room line items.')
                ->required(),
            'adjustment' => $schema->number()->description('Optional signed rounding/adjustment amount in INR.'),
            'applied_advance_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->description('Optional unconsumed advance IDs from list_unconsumed_advances to apply to this invoice.'),
            'payment_amount' => $schema->number()->min(0)->description('Optional initial payment amount received in INR.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID from get_reference_data for the initial payment.'),
            'payment_date' => $schema->string()->description('Optional payment date (YYYY-MM-DD) for the initial/split payment. Defaults to invoice_date.'),
            'split_payment_amount' => $schema->number()->min(0)->description('Optional second split payment amount in INR.'),
            'split_payment_method_id' => $schema->integer()->min(1)->description('Optional account ID from get_reference_data for the split payment.'),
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.room_id' => ['required', 'integer', 'exists:rooms,id'],
            'items.*.nights' => ['required', 'integer', 'min:1'],
            'items.*.base_rate' => ['nullable', 'numeric', 'min:0'],
            'items.*.gst_rate_id' => ['required', 'integer', 'exists:gst_rates,id'],
            'items.*.discount_type' => ['nullable', 'in:percentage,fixed'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'adjustment' => ['nullable', 'numeric'],
            'applied_advance_ids' => ['nullable', 'array'],
            'applied_advance_ids.*' => ['integer', 'exists:advances,id'],
            'payment_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
            'split_payment_amount' => ['nullable', 'numeric', 'min:0'],
            'split_payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
        ]);

        try {
            $invoice = $invoiceService->createInvoice($validated);
        } catch (InvalidArgumentException|ModelNotFoundException $e) {
            return Response::error($e->getMessage());
        }

        return $this->jsonResponse([
            'message' => "Invoice {$invoice->invoice_number} created successfully.",
            'invoice' => $this->serializeInvoice($invoice, true),
        ]);
    }
}
