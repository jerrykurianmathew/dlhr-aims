<?php

namespace App\Mcp\Tools;

use App\Services\ReportService;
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
class GetReportSummaryTool extends AimsTool
{
    protected string $name = 'get_report_summary';

    protected string $title = 'Get Report Summary';

    protected string $description = 'Get financial report summary (accrual revenue, GST liability, cash collected, advances, operational expenses, owner drawings, net P&L, cash flow, and Section 44AB cash vs digital split) for a period. Restricted to Admin and CA roles.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum(['daily', 'weekly', 'monthly', 'yearly', 'fy', 'custom'])->description('Reporting period granularity (default: monthly). Use "fy" for Indian Financial Year (Apr 1 - Mar 31).'),
            'ref_date' => $schema->string()->description('Reference date (YYYY-MM-DD) for daily/weekly/monthly/yearly periods. Defaults to today.'),
            'start_date' => $schema->string()->description('Start date (YYYY-MM-DD), used when period is custom.'),
            'end_date' => $schema->string()->description('End date (YYYY-MM-DD), used when period is custom.'),
        ];
    }

    public function handle(Request $request, ReportService $reportService): Response
    {
        $user = $this->requireReportsUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly,fy,custom'],
            'ref_date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $summary = $reportService->getSummary(
            (string) ($validated['period'] ?? 'monthly'),
            $validated['ref_date'] ?? null,
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null,
        );

        $kpis = $reportService->getHospitalityKpis($summary['startDate'], $summary['endDate']);

        return $this->jsonResponse([
            'period' => $summary['period'],
            'label' => $summary['label'],
            'start_date' => $summary['startDate'],
            'end_date' => $summary['endDate'],
            'invoice_count' => $summary['invoiceCount'],
            'accrual_revenue_excl_gst' => round($summary['actualRevenue'], 2),
            'gst_liability' => round($summary['gstLiability'], 2),
            'total_billed_incl_gst' => round($summary['totalIncome'], 2),
            'invoice_cash_collected' => round($summary['invoiceCashCollected'], 2),
            'advances_received' => round($summary['totalAdvances'], 2),
            'operational_expenses' => round($summary['totalExpenses'], 2),
            'owner_drawings' => round($summary['totalDrawings'], 2),
            'net_operational_profit' => round($summary['netIncome'], 2),
            'true_cash_flow' => round($summary['trueCashFlow'], 2),
            'hospitality_kpis' => $kpis,
            'receipts_breakdown' => [
                'total' => round($summary['totalGrossReceipts'], 2),
                'cash' => round($summary['cashReceipts'], 2),
                'digital' => round($summary['digitalReceipts'], 2),
                'cash_percentage' => round($summary['cashReceiptPercentage'], 2),
            ],
            'payments_breakdown' => [
                'total' => round($summary['totalGrossPayments'], 2),
                'cash' => round($summary['cashPayments'], 2),
                'digital' => round($summary['digitalPayments'], 2),
                'cash_percentage' => round($summary['cashPaymentPercentage'], 2),
            ],
            'operational_expenses_by_category' => $summary['operationalExpenseSummary']->map(fn ($row) => [
                'category_name' => $row->category_name,
                'tx_count' => $row->tx_count,
                'cash_amount' => round($row->cash_amount, 2),
                'digital_amount' => round($row->digital_amount, 2),
                'total_amount' => round($row->total_amount, 2),
                'flags' => $row->flags,
            ])->values()->all(),
        ]);
    }
}
