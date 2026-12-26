<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Carbon\Carbon;

class ReportService
{
    /**
     * Resolve start/end dates and display labels for a reporting period.
     */
    public function resolvePeriod(
        string $period = 'monthly',
        ?string $refDate = null,
        ?string $startDate = null,
        ?string $endDate = null,
    ): array {
        $refDateValue = $refDate ?: Carbon::today()->toDateString();
        $ref = Carbon::parse($refDateValue);

        switch ($period) {
            case 'daily':
                $start = $ref->copy()->startOfDay();
                $end = $ref->copy()->endOfDay();
                $label = $start->format('d M Y');
                $prevDate = $ref->copy()->subDay()->toDateString();
                $nextDate = $ref->copy()->addDay()->toDateString();
                break;
            case 'weekly':
                $start = $ref->copy()->startOfWeek();
                $end = $ref->copy()->endOfWeek();
                $label = $start->format('d M') . ' - ' . $end->format('d M Y');
                $prevDate = $ref->copy()->subWeek()->toDateString();
                $nextDate = $ref->copy()->addWeek()->toDateString();
                break;
            case 'yearly':
                $start = $ref->copy()->startOfYear();
                $end = $ref->copy()->endOfYear();
                $label = $start->format('Y');
                $prevDate = $ref->copy()->subYear()->toDateString();
                $nextDate = $ref->copy()->addYear()->toDateString();
                break;
            case 'custom':
                $start = Carbon::parse($startDate ?: Carbon::today()->toDateString())->startOfDay();
                $end = Carbon::parse($endDate ?: Carbon::today()->toDateString())->endOfDay();
                $label = $start->format('d M Y') . ' - ' . $end->format('d M Y');
                $prevDate = null;
                $nextDate = null;
                break;
            case 'monthly':
            default:
                $period = 'monthly';
                $start = $ref->copy()->startOfMonth();
                $end = $ref->copy()->endOfMonth();
                $label = $start->format('F Y');
                $prevDate = $ref->copy()->subMonthsNoOverflow(1)->startOfMonth()->toDateString();
                $nextDate = $ref->copy()->addMonthsNoOverflow(1)->startOfMonth()->toDateString();
                break;
        }

        return [
            'period' => $period,
            'refDate' => $refDateValue,
            'label' => $label,
            'prevDate' => $prevDate,
            'nextDate' => $nextDate,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
        ];
    }

    /**
     * Compute P&L, cash flow, cash/digital split, and expense summary for a reporting period.
     */
    public function getSummary(
        string $period = 'monthly',
        ?string $refDate = null,
        ?string $startDate = null,
        ?string $endDate = null,
    ): array {
        $periodData = $this->resolvePeriod($period, $refDate, $startDate, $endDate);
        $rangeStart = $periodData['startDate'];
        $rangeEnd = $periodData['endDate'];

        // 1. Accrual Revenue vs. GST Liability
        $invoiceCount = Invoice::whereBetween('invoice_date', [$rangeStart, $rangeEnd])->count();

        $actualRevenue = (float) Invoice::whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $invoiceGstLiability = (float) Invoice::whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->sum('gst_amount');

        $advanceGstReceived = (float) Advance::whereBetween('date', [$rangeStart, $rangeEnd])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->sum('gst_amount');

        $advanceGstAdjusted = (float) Advance::whereNotNull('invoice_id')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->whereHas('invoice', function ($query) use ($rangeStart, $rangeEnd) {
                $query->whereBetween('invoice_date', [$rangeStart, $rangeEnd]);
            })
            ->sum('gst_amount');

        // Net GST Liability for the period (aligns with GSTR-1 Table 11A advances received - Table 11B adjusted)
        $gstLiability = max(0.0, $invoiceGstLiability + $advanceGstReceived - $advanceGstAdjusted);

        $totalIncome = $actualRevenue + $invoiceGstLiability;

        // 2. Cash Collected from Invoices (Checkout + Subsequent Payments, excluding prior advances)
        $checkoutCash = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->selectRaw('COALESCE(SUM(COALESCE(payment_amount, 0) + COALESCE(split_payment_amount, 0)), 0) as cash')
            ->value('cash');

        $subsequentCash = (float) InvoicePayment::whereBetween('payment_date', [$rangeStart, $rangeEnd])
            ->sum('amount');

        $invoiceCashCollected = $checkoutCash + $subsequentCash;

        $totalAdvances = (float) Advance::whereBetween('date', [$rangeStart, $rangeEnd])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->sum('amount');

        $totalExpenses = (float) Expense::whereBetween('date', [$rangeStart, $rangeEnd])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', true);
            })
            ->sum('amount');

        $totalDrawings = (float) Expense::whereBetween('date', [$rangeStart, $rangeEnd])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->sum('amount');

        // Net Operational Profit (P&L): True Revenue (excl. GST) - Operational Expenses
        $netIncome = $actualRevenue - $totalExpenses;

        // True Cash Flow: (Cash Collected from Invoices + Advances Received) - (Operational Expenses + Owner Drawings)
        $trueCashFlow = ($invoiceCashCollected + $totalAdvances) - ($totalExpenses + $totalDrawings);

        // 3. Cash vs. Digital Receipts and Payments (Section 44AB)
        $cashAccountIds = Account::whereRaw('LOWER(name) LIKE ?', ['%cash%'])->pluck('id')->toArray();

        $cashAdvances = (float) Advance::whereBetween('date', [$rangeStart, $rangeEnd])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');

        $cashPrimaryInvoice = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('payment_amount');

        $cashSplitInvoice = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->whereIn('split_payment_method_id', $cashAccountIds)
            ->sum('split_payment_amount');

        $cashSubsequentPayments = (float) InvoicePayment::whereBetween('payment_date', [$rangeStart, $rangeEnd])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');

        $totalGrossReceipts = $invoiceCashCollected + $totalAdvances;
        $cashReceipts = $cashAdvances + $cashPrimaryInvoice + $cashSplitInvoice + $cashSubsequentPayments;
        $digitalReceipts = max(0.0, $totalGrossReceipts - $cashReceipts);
        $cashReceiptPercentage = $totalGrossReceipts > 0 ? ($cashReceipts / $totalGrossReceipts) * 100 : 0.0;

        $totalGrossPayments = $totalExpenses + $totalDrawings;
        $cashPayments = (float) Expense::whereBetween('date', [$rangeStart, $rangeEnd])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');
        $digitalPayments = max(0.0, $totalGrossPayments - $cashPayments);
        $cashPaymentPercentage = $totalGrossPayments > 0 ? ($cashPayments / $totalGrossPayments) * 100 : 0.0;

        // 4. Proprietor's Capital & Drawings Ledger
        $drawingsLedger = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$rangeStart, $rangeEnd])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // 5. Operational Expense Summary with Section 43B(h) / TDS / 40A(3) Flags
        $operationalExpensesList = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$rangeStart, $rangeEnd])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', true);
            })
            ->get();

        $operationalExpenseSummary = $operationalExpensesList
            ->groupBy('expense_category_id')
            ->map(function ($items) use ($cashAccountIds) {
                $categoryName = $items->first()->category->name ?? 'Uncategorized';
                $totalAmount = (float) $items->sum('amount');
                $cashAmount = (float) $items->whereIn('payment_method_id', $cashAccountIds)->sum('amount');
                $digitalAmount = max(0.0, $totalAmount - $cashAmount);
                $maxSingle = (float) $items->max('amount');
                $maxSingleCash = (float) ($items->whereIn('payment_method_id', $cashAccountIds)->max('amount') ?? 0);

                $flags = [];
                if (preg_match('/(commission|ota|makemytrip|agoda|goibibo|booking|agent|broker)/i', $categoryName)) {
                    $flags[] = 'Check Sec 194H TDS (Commission)';
                }
                if (preg_match('/(contractor|maintenance|repair|civil|labour|security|housekeeping)/i', $categoryName) && ($maxSingle >= 30000 || $totalAmount >= 100000)) {
                    $flags[] = 'Check Sec 194C TDS (Contractor)';
                }
                if (preg_match('/(rent|lease)/i', $categoryName) && $totalAmount >= 240000) {
                    $flags[] = 'Check Sec 194I TDS (Rent)';
                }
                if ($maxSingleCash > 10000) {
                    $flags[] = 'Sec 40A(3) Alert: Single Cash > ₹10,000';
                }

                return (object) [
                    'category_name' => $categoryName,
                    'tx_count' => $items->count(),
                    'cash_amount' => $cashAmount,
                    'digital_amount' => $digitalAmount,
                    'max_single' => $maxSingle,
                    'total_amount' => $totalAmount,
                    'flags' => $flags,
                ];
            })
            ->sortByDesc('total_amount')
            ->values();

        return array_merge($periodData, compact(
            'invoiceCount', 'actualRevenue', 'gstLiability', 'invoiceGstLiability', 'advanceGstReceived', 'advanceGstAdjusted', 'totalIncome',
            'invoiceCashCollected', 'totalAdvances', 'totalExpenses', 'totalDrawings',
            'netIncome', 'trueCashFlow',
            'totalGrossReceipts', 'digitalReceipts', 'cashReceipts', 'cashReceiptPercentage',
            'totalGrossPayments', 'digitalPayments', 'cashPayments', 'cashPaymentPercentage',
            'drawingsLedger', 'operationalExpenseSummary'
        ));
    }
}
