<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetInvoiceTool extends AimsTool
{
    protected string $name = 'get_invoice';

    protected string $title = 'Get Invoice';

    protected string $description = 'Fetch complete details for a single invoice (including line items, GST breakdown, initial payment, payment history, and PDF URL) by invoice_id or invoice_number.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->min(1)->description('Numeric database ID of the invoice (provide either invoice_id or invoice_number).'),
            'invoice_number' => $schema->string()->max(100)->description('Invoice number string such as INV-2612-0001 (provide either invoice_id or invoice_number).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'integer', 'min:1', 'required_without:invoice_number'],
            'invoice_number' => ['nullable', 'string', 'max:100', 'required_without:invoice_id'],
        ]);

        $query = Invoice::with(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);

        $invoice = !empty($validated['invoice_id'])
            ? $query->find($validated['invoice_id'])
            : $query->where('invoice_number', $validated['invoice_number'])->first();

        if (!$invoice) {
            return Response::error('Invoice not found.');
        }

        return $this->jsonResponse($this->serializeInvoice($invoice, true));
    }
}
