<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class AddInvoicePaymentTool extends AimsTool
{
    protected string $name = 'add_invoice_payment';

    protected string $title = 'Add Invoice Payment';

    protected string $description = 'Record a subsequent payment against an existing invoice (looked up by invoice_id or invoice_number) and update its remaining balance_due.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->min(1)->description('Database ID of the invoice (provide either invoice_id or invoice_number).'),
            'invoice_number' => $schema->string()->max(100)->description('Invoice number such as INV-2612-0001 (provide either invoice_id or invoice_number).'),
            'amount' => $schema->number()->min(0.01)->description('Payment amount in INR (minimum 0.01).')->required(),
            'payment_date' => $schema->string()->description('Payment date in YYYY-MM-DD format (defaults to today).'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
            'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
            'notes' => $schema->string()->max(1000)->description('Optional payment reference or notes (e.g. UTR, cheque number).'),
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (empty($request->get('payment_date'))) {
            $request->merge(['payment_date' => date('Y-m-d')]);
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'integer', 'min:1', 'required_without:invoice_number'],
            'invoice_number' => ['nullable', 'string', 'max:100', 'required_without:invoice_id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice = !empty($validated['invoice_id'])
            ? Invoice::find($validated['invoice_id'])
            : Invoice::where('invoice_number', $validated['invoice_number'])->first();

        if (!$invoice) {
            return Response::error('Invoice not found.');
        }

        try {
            $validated['payment_method_id'] = $this->resolveAccountId(
                isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                $validated['payment_method'] ?? null,
            );

            $payment = $invoiceService->addPayment($invoice, $validated);
        } catch (InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.add_invoice_payment', $e->getMessage(), 'invoice', $invoice->id, $invoice->invoice_number, null, $user->id);

            return Response::error($e->getMessage());
        }

        $invoice->refresh();

        EventLog::record(
            'mcp',
            'success',
            'mcp.add_invoice_payment',
            'Recorded payment of ₹' . number_format((float) $payment->amount, 2) . " against {$invoice->invoice_number} via MCP.",
            'invoice',
            $invoice->id,
            $invoice->invoice_number,
            ['payment_id' => $payment->id, 'amount' => round((float) $payment->amount, 2)],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Payment of ₹" . number_format((float) $payment->amount, 2) . " recorded against {$invoice->invoice_number}.",
            'payment' => [
                'id' => $payment->id,
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'amount' => round((float) $payment->amount, 2),
                'payment_date' => $payment->payment_date,
                'payment_method_id' => $payment->payment_method_id,
                'payment_method' => $payment->account?->name,
                'notes' => $payment->notes,
                'receipt_url' => route('invoices.payments.receipt', [$invoice, $payment]),
            ],
            'updated_balance_due' => round((float) $invoice->balance_due, 2),
        ]);
    }
}
