<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Expense;
use App\Models\Advance;
use App\Models\Account;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public static function gstStateName(?string $gstin): string
    {
        if (!$gstin || strlen(trim($gstin)) < 2) {
            return '32-Kerala';
        }
        $code = substr(trim($gstin), 0, 2);
        $states = [
            '01' => '01-Jammu & Kashmir', '02' => '02-Himachal Pradesh', '03' => '03-Punjab',
            '04' => '04-Chandigarh', '05' => '05-Uttarakhand', '06' => '06-Haryana',
            '07' => '07-Delhi', '08' => '08-Rajasthan', '09' => '09-Uttar Pradesh',
            '10' => '10-Bihar', '18' => '18-Assam', '19' => '19-West Bengal',
            '20' => '20-Jharkhand', '21' => '21-Odisha', '22' => '22-Chhattisgarh',
            '23' => '23-Madhya Pradesh', '24' => '24-Gujarat', '27' => '27-Maharashtra',
            '29' => '29-Karnataka', '30' => '30-Goa', '32' => '32-Kerala',
            '33' => '33-Tamil Nadu', '34' => '34-Puducherry', '36' => '36-Telangana',
            '37' => '37-Andhra Pradesh',
        ];
        return $states[$code] ?? ($code . '-Other State');
    }

    private function resolvePeriod(Request $request): array
    {
        $period = $request->query('period', 'monthly');
        $refDate = $request->query('ref_date', Carbon::today()->toDateString());
        $ref = Carbon::parse($refDate);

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
                $start = Carbon::parse($request->query('start_date', Carbon::today()->toDateString()))->startOfDay();
                $end = Carbon::parse($request->query('end_date', Carbon::today()->toDateString()))->endOfDay();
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
            'refDate' => $refDate,
            'label' => $label,
            'prevDate' => $prevDate,
            'nextDate' => $nextDate,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
        ];
    }

    public function index(Request $request)
    {
        $periodData = $this->resolvePeriod($request);
        extract($periodData);

        // 1. Accrual Revenue vs. GST Liability
        $invoiceCount = Invoice::whereBetween('invoice_date', [$startDate, $endDate])->count();

        $actualRevenue = (float) Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $gstLiability = (float) Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->sum('gst_amount');

        $totalIncome = $actualRevenue + $gstLiability;

        // 2. Cash Collected from Invoices (Checkout + Subsequent Payments, excluding prior advances)
        $checkoutCash = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(COALESCE(payment_amount, 0) + COALESCE(split_payment_amount, 0)), 0) as cash')
            ->value('cash');

        $subsequentCash = (float) InvoicePayment::whereBetween('payment_date', [$startDate, $endDate])
            ->sum('amount');

        $invoiceCashCollected = $checkoutCash + $subsequentCash;

        $totalAdvances = (float) Advance::whereBetween('date', [$startDate, $endDate])
            ->sum('amount');

        $totalExpenses = (float) Expense::whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', true);
            })
            ->sum('amount');

        $totalDrawings = (float) Expense::whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->sum('amount');

        // Net Operational Profit (P&L): True Revenue (excl. GST) - Operational Expenses
        $netIncome = $actualRevenue - $totalExpenses;

        // True Cash Flow: (Cash Collected from Invoices + Advances Received) - (Operational Expenses + Owner Drawings)
        $trueCashFlow = ($invoiceCashCollected + $totalAdvances) - ($totalExpenses + $totalDrawings);

        // 3. GST Return Filing Sections (GSTR-1 & 3B Prep)
        // 3A. B2B Sales Register (Table 4A of GSTR-1)
        $gstr1B2b = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->whereNotNull('clients.gst_number')
            ->where('clients.gst_number', '!=', '')
            ->selectRaw('
                clients.gst_number,
                COALESCE(NULLIF(clients.company_name, ""), clients.name) as recipient_name,
                invoices.id as invoice_id,
                invoices.invoice_number,
                invoices.invoice_date,
                invoices.total_amount as invoice_value,
                gst_rates.rate_percentage,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                SUM(invoice_items.total) as item_total
            ')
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
                $row->place_of_supply = self::gstStateName($row->gst_number);
                return $row;
            });

        // 3B. B2C Sales Register (Table 7 of GSTR-1)
        $gstr1B2c = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(function ($q) {
                $q->whereNull('clients.gst_number')
                  ->orWhere('clients.gst_number', '=', '');
            })
            ->selectRaw('
                "32-Kerala" as place_of_supply,
                gst_rates.rate_percentage,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                SUM(invoice_items.total) as total_value
            ')
            ->groupBy('gst_rates.id', 'gst_rates.rate_percentage')
            ->orderBy('gst_rates.rate_percentage', 'asc')
            ->get();

        // 3C. HSN/SAC Summary (Table 12 of GSTR-1)
        $gstr1Hsn = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->selectRaw('
                "996311" as sac_code,
                "Room Accommodation / Lodging Services" as description,
                "DAY-DAYS" as uqc,
                gst_rates.rate_percentage,
                SUM(invoice_items.nights) as total_quantity,
                SUM(invoice_items.amount) as taxable_value,
                0 as igst,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                0 as cess,
                SUM(invoice_items.total) as total_value
            ')
            ->groupBy('gst_rates.id', 'gst_rates.rate_percentage')
            ->orderBy('gst_rates.rate_percentage', 'asc')
            ->get();

        // Combined GST Summary (B2B vs B2C)
        $gstSummary = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->selectRaw('
                gst_rates.rate_percentage,
                CASE WHEN clients.gst_number IS NOT NULL AND clients.gst_number != "" THEN "B2B" ELSE "B2C" END as sale_type,
                SUM(invoice_items.amount) as taxable_value, 
                SUM(invoice_items.cgst) as cgst, 
                SUM(invoice_items.sgst) as sgst, 
                SUM(invoice_items.total) as total_value
            ')
            ->groupBy('gst_rates.id', 'gst_rates.rate_percentage', 'sale_type')
            ->orderBy('sale_type')
            ->orderBy('gst_rates.rate_percentage')
            ->get();

        // 4. Tax Audit Threshold Report (Section 44AB — Cash vs. Digital Turnover & Payments)
        $cashAccountIds = Account::whereRaw('LOWER(name) LIKE ?', ['%cash%'])->pluck('id')->toArray();

        $cashAdvances = (float) Advance::whereBetween('date', [$startDate, $endDate])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');

        $cashPrimaryInvoice = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$startDate, $endDate])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('payment_amount');

        $cashSplitInvoice = (float) Invoice::whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$startDate, $endDate])
            ->whereIn('split_payment_method_id', $cashAccountIds)
            ->sum('split_payment_amount');

        $cashSubsequentPayments = (float) InvoicePayment::whereBetween('payment_date', [$startDate, $endDate])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');

        $totalGrossReceipts = $invoiceCashCollected + $totalAdvances;
        $cashReceipts = $cashAdvances + $cashPrimaryInvoice + $cashSplitInvoice + $cashSubsequentPayments;
        $digitalReceipts = max(0, $totalGrossReceipts - $cashReceipts);
        $cashReceiptPercentage = $totalGrossReceipts > 0 ? ($cashReceipts / $totalGrossReceipts) * 100 : 0;

        $totalGrossPayments = $totalExpenses + $totalDrawings;
        $cashPayments = (float) Expense::whereBetween('date', [$startDate, $endDate])
            ->whereIn('payment_method_id', $cashAccountIds)
            ->sum('amount');
        $digitalPayments = max(0, $totalGrossPayments - $cashPayments);
        $cashPaymentPercentage = $totalGrossPayments > 0 ? ($cashPayments / $totalGrossPayments) * 100 : 0;

        // 5. Proprietor's Capital & Drawings Ledger
        $drawingsLedger = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // 6. Operational Expense Summary with Section 43B(h) / TDS / 40A(3) Flags
        $operationalExpensesList = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$startDate, $endDate])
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
                $digitalAmount = max(0, $totalAmount - $cashAmount);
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

        return view('reports.index', compact(
            'period', 'refDate', 'label', 'prevDate', 'nextDate',
            'startDate', 'endDate', 'invoiceCount', 'actualRevenue', 'gstLiability', 'totalIncome',
            'invoiceCashCollected', 'totalAdvances', 'totalExpenses', 'totalDrawings',
            'netIncome', 'trueCashFlow', 'gstSummary',
            'gstr1B2b', 'gstr1B2c', 'gstr1Hsn',
            'totalGrossReceipts', 'digitalReceipts', 'cashReceipts', 'cashReceiptPercentage',
            'totalGrossPayments', 'digitalPayments', 'cashPayments', 'cashPaymentPercentage',
            'drawingsLedger', 'operationalExpenseSummary'
        ));
    }

    public function exportCsv(Request $request, string $type): StreamedResponse
    {
        $periodData = $this->resolvePeriod($request);
        $startDate = $periodData['startDate'];
        $endDate = $periodData['endDate'];
        $filename = "DLHR_{$type}_{$startDate}_to_{$endDate}.csv";

        return response()->streamDownload(function () use ($type, $startDate, $endDate) {
            $out = fopen('php://output', 'w');

            if ($type === 'gstr1-b2b') {
                fputcsv($out, [
                    'GSTIN/UIN of Recipient',
                    'Receiver Name',
                    'Invoice Number',
                    'Invoice Date',
                    'Invoice Value',
                    'Place Of Supply',
                    'Reverse Charge',
                    'Invoice Type',
                    'Rate',
                    'Taxable Value',
                    'Central Tax Amount',
                    'State/UT Tax Amount',
                    'Cess Amount',
                ]);

                $rows = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                    ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
                    ->join('clients', 'clients.id', '=', 'invoices.client_id')
                    ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
                    ->whereNotNull('clients.gst_number')
                    ->where('clients.gst_number', '!=', '')
                    ->selectRaw('
                        clients.gst_number,
                        COALESCE(NULLIF(clients.company_name, ""), clients.name) as recipient_name,
                        invoices.invoice_number,
                        invoices.invoice_date,
                        invoices.total_amount as invoice_value,
                        gst_rates.rate_percentage,
                        SUM(invoice_items.amount) as taxable_value,
                        SUM(invoice_items.cgst) as cgst,
                        SUM(invoice_items.sgst) as sgst
                    ')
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
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->gst_number,
                        $r->recipient_name,
                        $r->invoice_number,
                        Carbon::parse($r->invoice_date)->format('d-M-Y'),
                        number_format((float) $r->invoice_value, 2, '.', ''),
                        self::gstStateName($r->gst_number),
                        'N',
                        'Regular',
                        number_format((float) $r->rate_percentage, 2, '.', ''),
                        number_format((float) $r->taxable_value, 2, '.', ''),
                        number_format((float) $r->cgst, 2, '.', ''),
                        number_format((float) $r->sgst, 2, '.', ''),
                        '0.00',
                    ]);
                }
            } elseif ($type === 'gstr1-b2c') {
                fputcsv($out, [
                    'Type',
                    'Place Of Supply',
                    'Rate',
                    'Taxable Value',
                    'Central Tax Amount',
                    'State/UT Tax Amount',
                    'Cess Amount',
                ]);

                $rows = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                    ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
                    ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
                    ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
                    ->where(function ($q) {
                        $q->whereNull('clients.gst_number')
                          ->orWhere('clients.gst_number', '=', '');
                    })
                    ->selectRaw('
                        gst_rates.rate_percentage,
                        SUM(invoice_items.amount) as taxable_value,
                        SUM(invoice_items.cgst) as cgst,
                        SUM(invoice_items.sgst) as sgst
                    ')
                    ->groupBy('gst_rates.id', 'gst_rates.rate_percentage')
                    ->orderBy('gst_rates.rate_percentage', 'asc')
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        'OE',
                        '32-Kerala',
                        number_format((float) $r->rate_percentage, 2, '.', ''),
                        number_format((float) $r->taxable_value, 2, '.', ''),
                        number_format((float) $r->cgst, 2, '.', ''),
                        number_format((float) $r->sgst, 2, '.', ''),
                        '0.00',
                    ]);
                }
            } elseif ($type === 'gstr1-hsn') {
                fputcsv($out, [
                    'HSN/SAC',
                    'Description',
                    'UQC',
                    'Total Quantity',
                    'Total Value',
                    'Rate',
                    'Taxable Value',
                    'Integrated Tax Amount',
                    'Central Tax Amount',
                    'State/UT Tax Amount',
                    'Cess Amount',
                ]);

                $rows = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                    ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
                    ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
                    ->selectRaw('
                        gst_rates.rate_percentage,
                        SUM(invoice_items.nights) as total_quantity,
                        SUM(invoice_items.amount) as taxable_value,
                        SUM(invoice_items.cgst) as cgst,
                        SUM(invoice_items.sgst) as sgst,
                        SUM(invoice_items.total) as total_value
                    ')
                    ->groupBy('gst_rates.id', 'gst_rates.rate_percentage')
                    ->orderBy('gst_rates.rate_percentage', 'asc')
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        '996311',
                        'Room Accommodation / Lodging Services',
                        'DAY-DAYS',
                        $r->total_quantity,
                        number_format((float) $r->total_value, 2, '.', ''),
                        number_format((float) $r->rate_percentage, 2, '.', ''),
                        number_format((float) $r->taxable_value, 2, '.', ''),
                        '0.00',
                        number_format((float) $r->cgst, 2, '.', ''),
                        number_format((float) $r->sgst, 2, '.', ''),
                        '0.00',
                    ]);
                }
            } elseif ($type === 'drawings-ledger') {
                if (!(auth()->user()?->canViewDrawings() ?? false)) {
                    abort(403);
                }
                fputcsv($out, [
                    'Date',
                    'Category',
                    'Description / Notes',
                    'Payment Method',
                    'Bank UTR / Reference',
                    'Amount (INR)',
                ]);

                $rows = Expense::with(['category', 'paymentMethod'])
                    ->whereBetween('date', [$startDate, $endDate])
                    ->whereHas('category', fn($q) => $q->where('is_operational', false))
                    ->orderBy('date', 'asc')
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->date,
                        $r->category->name ?? 'Owner Drawings',
                        $r->notes ?? '',
                        $r->paymentMethod->name ?? '',
                        $r->utr_number ?? '',
                        number_format((float) $r->amount, 2, '.', ''),
                    ]);
                }
            } elseif ($type === 'operational-expenses') {
                fputcsv($out, [
                    'Date',
                    'Category',
                    'Description / Notes',
                    'Payment Method',
                    'Bank UTR / Reference',
                    'Amount (INR)',
                ]);

                $rows = Expense::with(['category', 'paymentMethod'])
                    ->whereBetween('date', [$startDate, $endDate])
                    ->whereHas('category', fn($q) => $q->where('is_operational', true))
                    ->orderBy('date', 'asc')
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->date,
                        $r->category->name ?? '',
                        $r->notes ?? '',
                        $r->paymentMethod->name ?? '',
                        $r->utr_number ?? '',
                        number_format((float) $r->amount, 2, '.', ''),
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
