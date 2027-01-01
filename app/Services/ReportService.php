<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Room;
use App\Support\IndianMoney;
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
            case 'fy':
                // Indian Financial Year: April 1 to March 31
                $fyStartYear = $ref->month >= 4 ? $ref->year : $ref->year - 1;
                $start = Carbon::create($fyStartYear, 4, 1)->startOfDay();
                $end = Carbon::create($fyStartYear + 1, 3, 31)->endOfDay();
                $label = 'FY ' . $fyStartYear . '-' . substr((string) ($fyStartYear + 1), -2);
                $prevDate = $start->copy()->subYear()->toDateString();
                $nextDate = $start->copy()->addYear()->toDateString();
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

        // 1. Accrual Revenue vs. GST Liability (active invoices only)
        $invoiceCount = Invoice::active()->whereBetween('invoice_date', [$rangeStart, $rangeEnd])->count();

        $actualRevenue = (float) Invoice::active()->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $invoiceGstLiability = (float) Invoice::active()->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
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
                $query->active()->whereBetween('invoice_date', [$rangeStart, $rangeEnd]);
            })
            ->sum('gst_amount');

        // Net GST Liability for the period (aligns with GSTR-1 Table 11A advances received - Table 11B adjusted)
        $gstLiability = max(0.0, $invoiceGstLiability + $advanceGstReceived - $advanceGstAdjusted);

        $totalIncome = $actualRevenue + $invoiceGstLiability;

        // 2. Cash Collected from Invoices (Checkout + Subsequent Payments, excluding prior advances & cancelled invoices)
        $checkoutCash = (float) Invoice::active()->whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->selectRaw('COALESCE(SUM(COALESCE(payment_amount, 0) + COALESCE(split_payment_amount, 0)), 0) as cash')
            ->value('cash');

        $subsequentCash = (float) InvoicePayment::whereBetween('payment_date', [$rangeStart, $rangeEnd])
            ->whereHas('invoice', fn ($q) => $q->active())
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

        $cashPrimaryInvoice = (float) Invoice::active()->whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('payment_amount');

        $cashSplitInvoice = (float) Invoice::active()->whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$rangeStart, $rangeEnd])
            ->whereIn('split_payment_method_id', $cashAccountIds)
            ->sum('split_payment_amount');

        $cashSubsequentPayments = (float) InvoicePayment::whereBetween('payment_date', [$rangeStart, $rangeEnd])
            ->whereHas('invoice', fn ($q) => $q->active())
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

    /**
     * Build the complete GST filing dataset (GSTR-1 Tables 4A/7/11A/11B/12/13, GSTR-3B Table 3.1,
     * full invoice-wise sales register, and advance opening/closing roll-forward) for a date range.
     *
     * @return array<string, mixed>
     */
    public function getGstFilingData(string $startDate, string $endDate): array
    {
        // Table 4A: B2B Sales Register (active invoices only)
        $gstr1B2b = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->whereNotNull('clients.gst_number')
            ->where('clients.gst_number', '!=', '')
            ->selectRaw("
                clients.gst_number,
                CASE WHEN clients.company_name IS NOT NULL AND clients.company_name != '' THEN clients.company_name ELSE clients.name END as recipient_name,
                invoices.id as invoice_id,
                invoices.invoice_number,
                invoices.invoice_date,
                invoices.total_amount as invoice_value,
                gst_rates.rate_percentage,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.igst) as igst,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                SUM(invoice_items.total) as item_total
            ")
            ->groupBy(
                'invoices.id',
                'invoices.invoice_number',
                'invoices.invoice_date',
                'invoices.total_amount',
                'clients.gst_number',
                'clients.company_name',
                'clients.name',
                'gst_rates.id',
                'gst_rates.rate_percentage'
            )
            ->orderBy('invoices.invoice_date', 'asc')
            ->orderBy('invoices.invoice_number', 'asc')
            ->get()
            ->map(function ($row) {
                $row->place_of_supply = IndianMoney::gstStateName($row->gst_number);
                return $row;
            });

        // Table 7: B2C Sales Register (Rate-wise, active invoices only)
        $gstr1B2c = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->where(function ($q) {
                $q->whereNull('clients.gst_number')
                    ->orWhere('clients.gst_number', '=', '');
            })
            ->selectRaw("
                '32-Kerala' as place_of_supply,
                gst_rates.rate_percentage,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                SUM(invoice_items.total) as total_value
            ")
            ->groupBy('gst_rates.id', 'gst_rates.rate_percentage')
            ->orderBy('gst_rates.rate_percentage', 'asc')
            ->get();

        // Table 12: HSN/SAC Summary split into B2B (12A) and B2C (12B), grouped by SAC code
        $gstr1Hsn = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->selectRaw("
                CASE WHEN clients.gst_number IS NOT NULL AND clients.gst_number != '' THEN 'B2B' ELSE 'B2C' END as supply_type,
                COALESCE(NULLIF(invoice_items.sac_code, ''), '996311') as sac_code,
                gst_rates.rate_percentage,
                SUM(invoice_items.nights) as total_quantity,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.igst) as igst,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                0 as cess,
                SUM(invoice_items.total) as total_value
            ")
            ->groupBy('supply_type', 'sac_code', 'gst_rates.id', 'gst_rates.rate_percentage')
            ->orderBy('supply_type', 'asc')
            ->orderBy('sac_code', 'asc')
            ->orderBy('gst_rates.rate_percentage', 'asc')
            ->get()
            ->map(function ($row) {
                $meta = IndianMoney::sacDescription((string) $row->sac_code);
                $row->description = $meta['description'];
                $row->uqc = $meta['uqc'];

                return $row;
            });

        $gstr1HsnB2b = $gstr1Hsn->where('supply_type', 'B2B')->values();
        $gstr1HsnB2c = $gstr1Hsn->where('supply_type', 'B2C')->values();

        // Helper to split GST on an advance into IGST vs CGST/SGST
        $mapAdvanceTax = function (Advance $adv): Advance {
            $gst = round((float) ($adv->gst_amount ?? 0), 2);
            $isInterState = IndianMoney::isInterState($adv->client?->gst_number);
            $adv->place_of_supply = IndianMoney::gstStateName($adv->client?->gst_number);
            $adv->is_inter_state = $isInterState;
            $adv->rate_percentage = $adv->gstRate ? (float) $adv->gstRate->rate_percentage : 0.0;
            $adv->taxable_value = round($adv->taxable_amount !== null ? (float) $adv->taxable_amount : (float) $adv->amount, 2);
            if ($isInterState) {
                $adv->igst = $gst;
                $adv->cgst = 0.0;
                $adv->sgst = 0.0;
            } else {
                $cgst = round($gst / 2, 2);
                $adv->igst = 0.0;
                $adv->cgst = $cgst;
                $adv->sgst = round($gst - $cgst, 2);
            }

            return $adv;
        };

        // Table 11A: Advances Received in Period
        $gstr1Advances11a = Advance::with(['client', 'gstRate', 'invoice'])
            ->whereBetween('date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function (Advance $adv) use ($mapAdvanceTax, $startDate, $endDate) {
                $adv = $mapAdvanceTax($adv);
                $samePeriod = $adv->invoice !== null
                    && !$adv->invoice->isCancelled()
                    && $adv->invoice->invoice_date >= $startDate
                    && $adv->invoice->invoice_date <= $endDate;
                $adv->adjusted_same_period = $samePeriod;
                $adv->period_scope = $samePeriod ? 'Same-Month Adjusted' : 'Unadjusted at Month-End';

                return $adv;
            });

        $gstr1Advances11aPortal = $gstr1Advances11a
            ->reject(fn (Advance $a): bool => (bool) $a->adjusted_same_period)
            ->groupBy(fn (Advance $a): string => $a->place_of_supply . '|' . number_format((float) $a->rate_percentage, 2, '.', ''))
            ->map(fn ($group) => (object) [
                'place_of_supply' => $group->first()->place_of_supply,
                'rate_percentage' => (float) $group->first()->rate_percentage,
                'voucher_count' => $group->count(),
                'gross_amount' => round((float) $group->sum('amount'), 2),
                'taxable_value' => round((float) $group->sum('taxable_value'), 2),
                'igst' => round((float) $group->sum('igst'), 2),
                'cgst' => round((float) $group->sum('cgst'), 2),
                'sgst' => round((float) $group->sum('sgst'), 2),
            ])
            ->sortBy(fn ($r) => $r->place_of_supply . '|' . $r->rate_percentage)
            ->values();

        // Table 11B: Advances Adjusted Against Invoices Issued in Period
        $gstr1Advances11b = Advance::with(['client', 'gstRate', 'invoice'])
            ->whereNotNull('invoice_id')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereHas('invoice', fn ($q) => $q->active()->whereBetween('invoice_date', [$startDate, $endDate]))
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function (Advance $adv) use ($mapAdvanceTax, $startDate, $endDate) {
                $adv = $mapAdvanceTax($adv);
                $samePeriod = $adv->date >= $startDate && $adv->date <= $endDate;
                $adv->received_same_period = $samePeriod;
                $adv->period_scope = $samePeriod ? 'Same-Month Received' : 'Prior-Period Advance';

                return $adv;
            });

        $gstr1Advances11bPortal = $gstr1Advances11b
            ->reject(fn (Advance $a): bool => (bool) $a->received_same_period)
            ->groupBy(fn (Advance $a): string => $a->place_of_supply . '|' . number_format((float) $a->rate_percentage, 2, '.', ''))
            ->map(fn ($group) => (object) [
                'place_of_supply' => $group->first()->place_of_supply,
                'rate_percentage' => (float) $group->first()->rate_percentage,
                'voucher_count' => $group->count(),
                'gross_amount' => round((float) $group->sum('amount'), 2),
                'taxable_value' => round((float) $group->sum('taxable_value'), 2),
                'igst' => round((float) $group->sum('igst'), 2),
                'cgst' => round((float) $group->sum('cgst'), 2),
                'sgst' => round((float) $group->sum('sgst'), 2),
            ])
            ->sortBy(fn ($r) => $r->place_of_supply . '|' . $r->rate_percentage)
            ->values();

        // Dedicated GSTR-3B Table 3.1 Summary (Net Output Tax = Invoices + 11A - 11B)
        $taxableHsn = $gstr1Hsn->filter(fn ($r): bool => (float) $r->rate_percentage > 0.0);
        $exemptHsn = $gstr1Hsn->filter(fn ($r): bool => (float) $r->rate_percentage <= 0.0);

        $invTax = [
            'taxable' => round((float) $taxableHsn->sum('taxable_value'), 2),
            'igst' => round((float) $taxableHsn->sum('igst'), 2),
            'cgst' => round((float) $taxableHsn->sum('cgst'), 2),
            'sgst' => round((float) $taxableHsn->sum('sgst'), 2),
        ];
        $invTax['total_tax'] = round($invTax['igst'] + $invTax['cgst'] + $invTax['sgst'], 2);

        $taxable11a = $gstr1Advances11a->filter(fn (Advance $a): bool => (float) $a->rate_percentage > 0.0);
        $exempt11a = $gstr1Advances11a->filter(fn (Advance $a): bool => (float) $a->rate_percentage <= 0.0);
        $adv11aTax = [
            'taxable' => round((float) $taxable11a->sum('taxable_value'), 2),
            'igst' => round((float) $taxable11a->sum('igst'), 2),
            'cgst' => round((float) $taxable11a->sum('cgst'), 2),
            'sgst' => round((float) $taxable11a->sum('sgst'), 2),
        ];
        $adv11aTax['total_tax'] = round($adv11aTax['igst'] + $adv11aTax['cgst'] + $adv11aTax['sgst'], 2);

        $taxable11b = $gstr1Advances11b->filter(fn (Advance $a): bool => (float) $a->rate_percentage > 0.0);
        $exempt11b = $gstr1Advances11b->filter(fn (Advance $a): bool => (float) $a->rate_percentage <= 0.0);
        $adv11bTax = [
            'taxable' => round((float) $taxable11b->sum('taxable_value'), 2),
            'igst' => round((float) $taxable11b->sum('igst'), 2),
            'cgst' => round((float) $taxable11b->sum('cgst'), 2),
            'sgst' => round((float) $taxable11b->sum('sgst'), 2),
        ];
        $adv11bTax['total_tax'] = round($adv11bTax['igst'] + $adv11bTax['cgst'] + $adv11bTax['sgst'], 2);

        $net31a = [
            'taxable' => round($invTax['taxable'] + $adv11aTax['taxable'] - $adv11bTax['taxable'], 2),
            'igst' => round($invTax['igst'] + $adv11aTax['igst'] - $adv11bTax['igst'], 2),
            'cgst' => round($invTax['cgst'] + $adv11aTax['cgst'] - $adv11bTax['cgst'], 2),
            'sgst' => round($invTax['sgst'] + $adv11aTax['sgst'] - $adv11bTax['sgst'], 2),
        ];
        $net31a['total_tax'] = round($net31a['igst'] + $net31a['cgst'] + $net31a['sgst'], 2);

        // GSTR-3B Table 4: Eligible Input Tax Credit (ITC) from operational expenses with gst_amount > 0
        $itcItems = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', fn ($q) => $q->where('is_operational', true))
            ->where('gst_amount', '>', 0)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function (Expense $exp) {
                $gross = round((float) $exp->amount, 2);
                $gst = round((float) ($exp->gst_amount ?? 0), 2);
                $taxable = round(max(0.0, $gross - $gst), 2);
                $gstin = strtoupper(trim((string) ($exp->vendor_gstin ?? '')));
                $isInterState = $gstin !== '' && IndianMoney::isInterState($gstin);
                if ($isInterState) {
                    $igst = $gst;
                    $cgst = 0.0;
                    $sgst = 0.0;
                } else {
                    $igst = 0.0;
                    $cgst = round($gst / 2, 2);
                    $sgst = round($gst - $cgst, 2);
                }

                return (object) [
                    'id' => $exp->id,
                    'date' => $exp->date,
                    'vendor_name' => $exp->vendor_name ?: ($exp->category?->name ?? 'Vendor'),
                    'vendor_gstin' => $gstin,
                    'missing_gstin' => $gstin === '',
                    'invoice_reference' => $exp->invoice_reference ?: '',
                    'category_name' => $exp->category?->name ?? '',
                    'place_of_supply' => $gstin !== '' ? IndianMoney::gstStateName($gstin) : '32-Kerala',
                    'gross_amount' => $gross,
                    'taxable_value' => $taxable,
                    'igst' => $igst,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'total_tax' => $gst,
                ];
            });

        $itcSummary = [
            'count' => $itcItems->count(),
            'missing_gstin_count' => $itcItems->where('missing_gstin', true)->count(),
            'taxable' => round((float) $itcItems->sum('taxable_value'), 2),
            'igst' => round((float) $itcItems->sum('igst'), 2),
            'cgst' => round((float) $itcItems->sum('cgst'), 2),
            'sgst' => round((float) $itcItems->sum('sgst'), 2),
            'total_tax' => round((float) $itcItems->sum('total_tax'), 2),
            'items' => $itcItems,
        ];

        $netCashPayable = [
            'taxable' => $net31a['taxable'],
            'igst' => round(max(0.0, $net31a['igst'] - $itcSummary['igst']), 2),
            'cgst' => round(max(0.0, $net31a['cgst'] - $itcSummary['cgst']), 2),
            'sgst' => round(max(0.0, $net31a['sgst'] - $itcSummary['sgst']), 2),
            'total_tax' => round(max(0.0, $net31a['total_tax'] - $itcSummary['total_tax']), 2),
        ];

        $gstr3bSummary = [
            'invoices_taxable' => $invTax,
            'advances_11a' => $adv11aTax,
            'advances_11b' => $adv11bTax,
            'net_3_1_a' => $net31a,
            'itc_4_a' => $itcSummary,
            'net_cash_payable' => $netCashPayable,
            'nil_exempt_3_1_c' => round(
                (float) $exemptHsn->sum('taxable_value')
                + (float) $exempt11a->sum('taxable_value')
                - (float) $exempt11b->sum('taxable_value'),
                2
            ),
        ];

        // Table 13: Documents Issued Summary (Tax Invoices & Receipt Vouchers — includes cancelled invoices!)
        $allPeriodInvoices = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->orderBy('invoice_number', 'asc')
            ->get(['id', 'invoice_number', 'status']);
        $invoiceNumbers = $allPeriodInvoices->pluck('invoice_number')->values()->all();
        $invoiceCancelledCount = $allPeriodInvoices->filter(fn (Invoice $i): bool => $i->isCancelled())->count();

        $sequenceGaps = [];
        $subRanges = [];
        $groupedByPrefix = [];
        foreach ($allPeriodInvoices as $inv) {
            if (preg_match('/^(.*?)(\d+)$/', (string) $inv->invoice_number, $m)) {
                $groupedByPrefix[$m[1]][] = [
                    'num' => (int) $m[2],
                    'len' => strlen($m[2]),
                    'serial' => (string) $inv->invoice_number,
                    'cancelled' => $inv->isCancelled(),
                ];
            }
        }
        foreach ($groupedByPrefix as $prefix => $entries) {
            usort($entries, fn ($a, $b) => $a['num'] <=> $b['num']);
            $nums = array_column($entries, 'num');
            $padLen = max(array_column($entries, 'len'));
            $numSet = array_flip($nums);
            $min = $nums[0];
            $max = end($nums);
            if ($max - $min <= 500) {
                for ($n = $min; $n <= $max; $n++) {
                    if (!isset($numSet[$n])) {
                        $sequenceGaps[] = $prefix . str_pad((string) $n, $padLen, '0', STR_PAD_LEFT);
                    }
                }
            }

            // Build continuous sub-ranges for clean GSTR-1 Table 13 portal entry
            $current = null;
            foreach ($entries as $entry) {
                if ($current === null) {
                    $current = [
                        'from_serial' => $entry['serial'],
                        'to_serial' => $entry['serial'],
                        'last_num' => $entry['num'],
                        'total_count' => 1,
                        'cancelled_count' => $entry['cancelled'] ? 1 : 0,
                    ];
                } elseif ($entry['num'] === $current['last_num'] + 1) {
                    $current['to_serial'] = $entry['serial'];
                    $current['last_num'] = $entry['num'];
                    $current['total_count']++;
                    if ($entry['cancelled']) {
                        $current['cancelled_count']++;
                    }
                } else {
                    $current['net_issued'] = $current['total_count'] - $current['cancelled_count'];
                    unset($current['last_num']);
                    $subRanges[] = (object) $current;

                    $current = [
                        'from_serial' => $entry['serial'],
                        'to_serial' => $entry['serial'],
                        'last_num' => $entry['num'],
                        'total_count' => 1,
                        'cancelled_count' => $entry['cancelled'] ? 1 : 0,
                    ];
                }
            }
            if ($current !== null) {
                $current['net_issued'] = $current['total_count'] - $current['cancelled_count'];
                unset($current['last_num']);
                $subRanges[] = (object) $current;
            }
        }

        $allPeriodAdvances = Advance::whereBetween('date', [$startDate, $endDate])
            ->orderByRaw("COALESCE(receipt_number, '') asc")
            ->orderBy('id', 'asc')
            ->get();
        $rvNumbers = $allPeriodAdvances
            ->map(fn (Advance $a): string => $a->receipt_number ?: ('ADV-' . $a->id))
            ->values()
            ->all();
        $rvCancelled = $allPeriodAdvances
            ->filter(fn (Advance $a): bool => ($a->status ?? 'active') === 'cancelled')
            ->count();

        $gstr1Documents = [
            (object) [
                'nature' => 'Invoices for outward supply',
                'from_serial' => $invoiceNumbers[0] ?? '-',
                'to_serial' => $invoiceNumbers !== [] ? end($invoiceNumbers) : '-',
                'total_count' => count($invoiceNumbers),
                'cancelled_count' => $invoiceCancelledCount,
                'net_issued' => max(0, count($invoiceNumbers) - $invoiceCancelledCount),
                'sequence_gaps' => $sequenceGaps,
                'sub_ranges' => $subRanges,
            ],
            (object) [
                'nature' => 'Receipt Vouchers (Booking Advances)',
                'from_serial' => $rvNumbers[0] ?? '-',
                'to_serial' => $rvNumbers !== [] ? end($rvNumbers) : '-',
                'total_count' => count($rvNumbers),
                'cancelled_count' => $rvCancelled,
                'net_issued' => max(0, count($rvNumbers) - $rvCancelled),
                'sequence_gaps' => [],
                'sub_ranges' => [],
            ],
        ];

        // Advance Opening / Closing Roll-Forward
        $dayBeforeStart = Carbon::parse($startDate)->subDay()->toDateString();
        $allAdvancesUpToEnd = Advance::with(['invoice', 'client', 'gstRate', 'rooms'])
            ->whereDate('date', '<=', $endDate)
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $isCancelled = fn (Advance $a): bool => ($a->status ?? 'active') === 'cancelled';
        $isInvoicedOnOrBefore = fn (Advance $a, string $asOf): bool => $a->invoice !== null
            && !$a->invoice->isCancelled()
            && $a->invoice->invoice_date <= $asOf;

        $openingAdvances = $allAdvancesUpToEnd->filter(fn (Advance $a): bool => $a->date < $startDate
            && !$isCancelled($a)
            && !$isInvoicedOnOrBefore($a, $dayBeforeStart))->values();
        $receivedAdvances = $allAdvancesUpToEnd->filter(fn (Advance $a): bool => $a->date >= $startDate
            && $a->date <= $endDate
            && !$isCancelled($a))->values();
        $adjustedAdvances = $allAdvancesUpToEnd->filter(fn (Advance $a): bool => !$isCancelled($a)
            && $a->invoice !== null
            && !$a->invoice->isCancelled()
            && $a->invoice->invoice_date >= $startDate
            && $a->invoice->invoice_date <= $endDate)->values();
        $priorCancelledAdvances = collect();
        $samePeriodCancelledAdvances = $allAdvancesUpToEnd->filter(fn (Advance $a): bool => $a->date >= $startDate
            && $a->date <= $endDate
            && $isCancelled($a))->values();
        $closingAdvances = $allAdvancesUpToEnd->filter(fn (Advance $a): bool => $a->date <= $endDate
            && !$isCancelled($a)
            && !$isInvoicedOnOrBefore($a, $endDate))->values();

        $advanceRollForward = [
            'opening_count' => $openingAdvances->count(),
            'opening_total' => round((float) $openingAdvances->sum('amount'), 2),
            'received_count' => $receivedAdvances->count(),
            'received_total' => round((float) $receivedAdvances->sum('amount'), 2),
            'adjusted_count' => $adjustedAdvances->count(),
            'adjusted_total' => round((float) $adjustedAdvances->sum('amount'), 2),
            'prior_cancelled_count' => $priorCancelledAdvances->count(),
            'prior_cancelled_total' => round((float) $priorCancelledAdvances->sum('amount'), 2),
            'same_period_cancelled_count' => $samePeriodCancelledAdvances->count(),
            'same_period_cancelled_total' => round((float) $samePeriodCancelledAdvances->sum('amount'), 2),
            'closing_count' => $closingAdvances->count(),
            'closing_total' => round((float) $closingAdvances->sum('amount'), 2),
            'closing_gst_total' => round((float) $closingAdvances->sum('gst_amount'), 2),
            'closing_list' => $closingAdvances,
        ];

        // Full Invoice-wise Sales Register (B2B + B2C)
        $salesRegister = Invoice::with(['client', 'items.room', 'advances', 'payments.account'])
            ->whereBetween('invoice_date', [$startDate, $endDate])
            ->orderBy('invoice_date', 'asc')
            ->orderBy('invoice_number', 'asc')
            ->get();

        return compact(
            'gstr1B2b',
            'gstr1B2c',
            'gstr1Hsn',
            'gstr1HsnB2b',
            'gstr1HsnB2c',
            'gstr1Advances11a',
            'gstr1Advances11aPortal',
            'gstr1Advances11b',
            'gstr1Advances11bPortal',
            'gstr3bSummary',
            'gstr1Documents',
            'advanceRollForward',
            'salesRegister',
            'itcSummary',
        );
    }

    /**
     * Compute Hospitality KPIs (Occupancy %, ADR, RevPAR, Room vs Add-on Revenue) from active invoices.
     *
     * @return array<string, int|float>
     */
    public function getHospitalityKpis(string $startDate, string $endDate): array
    {
        $totalRooms = Room::count();
        $daysInPeriod = max(1, (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1);
        $availableRoomNights = $totalRooms * $daysInPeriod;

        $roomStats = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->where(fn ($q) => $q->whereNull('invoice_items.item_type')->orWhere('invoice_items.item_type', 'room'))
            ->whereNotNull('invoice_items.room_id')
            ->selectRaw('COALESCE(SUM(invoice_items.nights), 0) as nights_sold, COALESCE(SUM(invoice_items.amount), 0) as room_revenue')
            ->first();

        $addonRevenue = (float) InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->where(fn ($q) => $q->where('invoice_items.item_type', 'addon')->orWhereNull('invoice_items.room_id'))
            ->sum('invoice_items.amount');

        $roomNightsSold = (int) ($roomStats->nights_sold ?? 0);
        $roomRevenue = round((float) ($roomStats->room_revenue ?? 0), 2);
        $addonRevenue = round($addonRevenue, 2);

        $occupancyPct = $availableRoomNights > 0 ? round(($roomNightsSold / $availableRoomNights) * 100, 1) : 0.0;
        $adr = $roomNightsSold > 0 ? round($roomRevenue / $roomNightsSold, 2) : 0.0;
        $revpar = $availableRoomNights > 0 ? round($roomRevenue / $availableRoomNights, 2) : 0.0;

        return [
            'total_rooms' => $totalRooms,
            'days_in_period' => $daysInPeriod,
            'available_room_nights' => $availableRoomNights,
            'room_nights_sold' => $roomNightsSold,
            'room_revenue' => $roomRevenue,
            'addon_revenue' => $addonRevenue,
            'occupancy_pct' => $occupancyPct,
            'adr' => $adr,
            'revpar' => $revpar,
        ];
    }

    /**
     * Build a multi-month trend series ending in the month of $endDate.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMonthlyTrend(string $endDate, int $months = 6): array
    {
        $endMonth = Carbon::parse($endDate)->startOfMonth();
        $totalRooms = Room::count();
        $trend = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $mStart = $endMonth->copy()->subMonthsNoOverflow($i)->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $startStr = $mStart->toDateString();
            $endStr = $mEnd->toDateString();

            $revenue = (float) Invoice::active()
                ->whereBetween('invoice_date', [$startStr, $endStr])
                ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as rev')
                ->value('rev');

            $expenses = (float) Expense::whereBetween('date', [$startStr, $endStr])
                ->whereHas('category', fn ($q) => $q->where('is_operational', true))
                ->sum('amount');

            $nightsSold = (int) InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereBetween('invoices.invoice_date', [$startStr, $endStr])
                ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
                ->where(fn ($q) => $q->whereNull('invoice_items.item_type')->orWhere('invoice_items.item_type', 'room'))
                ->whereNotNull('invoice_items.room_id')
                ->sum('invoice_items.nights');

            $availableNights = $totalRooms * $mStart->daysInMonth;

            $trend[] = [
                'month' => $mStart->format('Y-m'),
                'label' => $mStart->format('M Y'),
                'revenue' => round($revenue, 2),
                'expenses' => round($expenses, 2),
                'net_profit' => round($revenue - $expenses, 2),
                'occupancy_pct' => $availableNights > 0 ? round(($nightsSold / $availableNights) * 100, 1) : 0.0,
            ];
        }

        return $trend;
    }
}
