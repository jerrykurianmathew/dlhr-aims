<?php

namespace App\Mcp\Tools;

use App\Services\ZohoBooksService;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(true)]
class ReconcileZohoTool extends AimsTool
{
    protected string $name = 'reconcile_zoho';

    protected string $title = 'Reconcile Zoho Books';

    protected string $description = 'Compare AIMS invoices, advances, and GST figures against live Zoho Books data for a given month (YYYY-MM). Restricted to Admin and CA roles.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()->description('Month to reconcile in YYYY-MM format (defaults to current month).'),
        ];
    }

    public function handle(Request $request, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireReportsUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (!$zohoBooksService->isConfigured()) {
            return Response::error('Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.');
        }

        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $month = (string) ($validated['month'] ?? Carbon::now()->format('Y-m'));
        $startDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();

        try {
            $rec = $zohoBooksService->reconcileMonth($startDate, $endDate);
        } catch (Throwable $e) {
            return Response::error('Zoho reconciliation failed: ' . $e->getMessage());
        }

        return $this->jsonResponse([
            'month' => $month,
            'start_date' => $rec['start_date'],
            'end_date' => $rec['end_date'],
            'aims_invoice_count' => $rec['aims_invoice_count'],
            'zoho_invoice_count' => $rec['zoho_invoice_count'],
            'aims_invoice_total' => $rec['aims_invoice_total'],
            'zoho_invoice_total' => $rec['zoho_invoice_total'],
            'invoice_total_diff' => $rec['invoice_total_diff'],
            'aims_advance_count' => $rec['aims_advance_count'],
            'zoho_advance_count' => $rec['zoho_advance_count'],
            'aims_advance_total' => $rec['aims_advance_total'],
            'zoho_advance_total' => $rec['zoho_advance_total'],
            'advance_total_diff' => $rec['advance_total_diff'],
            'aims_gst' => [
                'invoice_gst' => $rec['aims_invoice_gst'],
                'table_11a_received' => $rec['aims_adv_gst_received'],
                'table_11b_adjusted' => $rec['aims_adv_gst_adjusted'],
                'net_gst_liability' => $rec['aims_net_gst'],
            ],
            'unlinked_aims_invoices_count' => $rec['unlinked_aims_invoices']->count(),
            'orphan_zoho_advances_count' => count($rec['orphan_zoho_advances']),
            'duplicate_ref_advances_count' => count($rec['duplicate_ref_advances']),
            'unapplied_consumed_advances_count' => count($rec['unapplied_consumed_advances']),
            'zoho_advances_missing_tax_count' => count($rec['zoho_advances_missing_tax']),
            'lowercase_mode_payments_count' => count($rec['lowercase_mode_payments']),
            'zoho_open_invoices_count' => count($rec['zoho_open_invoices']),
            'orphan_zoho_advances' => array_map(fn (array $p) => [
                'payment_id' => $p['payment_id'] ?? null,
                'payment_number' => $p['payment_number'] ?? null,
                'reference_number' => $p['reference_number'] ?? null,
                'amount' => $p['amount'] ?? null,
                'date' => $p['date'] ?? null,
            ], $rec['orphan_zoho_advances']),
        ]);
    }
}
