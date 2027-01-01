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
use Throwable;

#[IsDestructive(true)]
#[IsOpenWorld(false)]
class CancelInvoiceTool extends AimsTool
{
    protected string $name = 'cancel_invoice';

    protected string $title = 'Cancel / Void Invoice';

    protected string $description = 'Cancel/void an invoice while preserving its serial number for GSTR-1 Table 13 and releasing any linked advances back to unconsumed status. By default also voids the corresponding Zoho Books invoice if synced.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'invoice_id' => $schema->integer()->min(1)->description('Numeric database ID of the invoice (provide either invoice_id or invoice_number).'),
            'invoice_number' => $schema->string()->max(100)->description('Invoice number such as INV-2701-0001 (provide either invoice_id or invoice_number).'),
            'reason' => $schema->string()->max(500)->description('Optional cancellation reason for audit trail.'),
            'void_in_zoho' => $schema->boolean()->description('If true (default), also voids the corresponding Zoho Books invoice when synced.'),
        ];
    }

    public function handle(Request $request, InvoiceService $invoiceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'invoice_id' => ['nullable', 'integer', 'min:1', 'required_without:invoice_number'],
            'invoice_number' => ['nullable', 'string', 'max:100', 'required_without:invoice_id'],
            'reason' => ['nullable', 'string', 'max:500'],
            'void_in_zoho' => ['nullable', 'boolean'],
        ]);

        $invoice = !empty($validated['invoice_id'])
            ? Invoice::find((int) $validated['invoice_id'])
            : Invoice::where('invoice_number', trim((string) $validated['invoice_number']))->first();

        if (!$invoice) {
            return Response::error('Invoice not found.');
        }

        $voidInZoho = array_key_exists('void_in_zoho', $validated) ? (bool) $validated['void_in_zoho'] : true;
        $hadZoho = !empty($invoice->zoho_invoice_id);

        try {
            $cancelled = $invoiceService->cancelInvoice($invoice, $validated['reason'] ?? null, $voidInZoho);
        } catch (InvalidArgumentException|Throwable $e) {
            EventLog::record('mcp', 'error', 'mcp.cancel_invoice', $e->getMessage(), 'invoice', $invoice->id, $invoice->invoice_number, null, $user->id);

            return Response::error($e->getMessage());
        }

        EventLog::record(
            'mcp',
            'warning',
            'mcp.cancel_invoice',
            "Cancelled invoice {$cancelled->invoice_number} via MCP.",
            'invoice',
            $cancelled->id,
            $cancelled->invoice_number,
            ['reason' => $validated['reason'] ?? null, 'void_in_zoho' => $voidInZoho && $hadZoho],
            $user->id
        );

        $msg = "Invoice {$cancelled->invoice_number} marked as cancelled (serial preserved for GSTR-1 Table 13).";
        if ($voidInZoho && $hadZoho) {
            $msg .= ' The corresponding Zoho Books invoice was voided.';
        }

        return $this->jsonResponse([
            'message' => $msg,
            'invoice' => $this->serializeInvoice($cancelled, true),
        ]);
    }
}
