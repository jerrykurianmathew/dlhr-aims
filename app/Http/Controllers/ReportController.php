<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Expense;
use App\Models\Advance;
use App\Models\Account;
use App\Services\ReportService;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
    ) {}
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
        return $this->reportService->resolvePeriod(
            (string) $request->query('period', 'monthly'),
            $request->query('ref_date'),
            $request->query('start_date'),
            $request->query('end_date'),
        );
    }

    public function index(Request $request)
    {
        $summary = $this->reportService->getSummary(
            (string) $request->query('period', 'monthly'),
            $request->query('ref_date'),
            $request->query('start_date'),
            $request->query('end_date'),
        );
        $startDate = $summary['startDate'];
        $endDate = $summary['endDate'];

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
                SUM(invoice_items.igst) as igst,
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
                SUM(invoice_items.igst) as igst,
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

        // 3D. GSTR-1 Table 11A (Advances Received) & Table 11B (Advances Adjusted)
        $gstr1Advances11a = Advance::with(['client', 'gstRate'])
            ->whereBetween('date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function (Advance $adv) {
                $gst = (float) ($adv->gst_amount ?? 0);
                $cgst = round($gst / 2, 2);
                $adv->place_of_supply = self::gstStateName($adv->client?->gst_number);
                $adv->rate_percentage = $adv->gstRate ? (float) $adv->gstRate->rate_percentage : 0.0;
                $adv->cgst = $cgst;
                $adv->sgst = round($gst - $cgst, 2);
                return $adv;
            });

        $gstr1Advances11b = Advance::with(['client', 'gstRate', 'invoice'])
            ->whereNotNull('invoice_id')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereHas('invoice', fn ($q) => $q->whereBetween('invoice_date', [$startDate, $endDate]))
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function (Advance $adv) {
                $gst = (float) ($adv->gst_amount ?? 0);
                $cgst = round($gst / 2, 2);
                $adv->place_of_supply = self::gstStateName($adv->client?->gst_number);
                $adv->rate_percentage = $adv->gstRate ? (float) $adv->gstRate->rate_percentage : 0.0;
                $adv->cgst = $cgst;
                $adv->sgst = round($gst - $cgst, 2);
                return $adv;
            });

        $channelBreakdown = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->selectRaw('COALESCE(NULLIF(source, ""), "Unspecified") as channel, COUNT(*) as invoice_count, SUM(taxable_amount + COALESCE(adjustment, 0)) as revenue, SUM(total_amount) as gross_total')
            ->groupBy('channel')
            ->orderByDesc('revenue')
            ->get();

        return view('reports.index', array_merge($summary, compact(
            'gstSummary',
            'gstr1B2b',
            'gstr1B2c',
            'gstr1Hsn',
            'gstr1Advances11a',
            'gstr1Advances11b',
            'channelBreakdown',
        )));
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
                    'Integrated Tax Amount',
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
                        SUM(invoice_items.igst) as igst,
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
                        number_format((float) $r->igst, 2, '.', ''),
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
                        SUM(invoice_items.igst) as igst,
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
                        number_format((float) $r->igst, 2, '.', ''),
                        number_format((float) $r->cgst, 2, '.', ''),
                        number_format((float) $r->sgst, 2, '.', ''),
                        '0.00',
                    ]);
                }
            } elseif ($type === 'gstr1-11a' || $type === 'gstr1-11b') {
                fputcsv($out, [
                    'Voucher No',
                    'Receipt Date',
                    'Customer / Client',
                    'Place Of Supply',
                    'Rate',
                    'Gross Advance (INR)',
                    'Taxable Value',
                    'Central Tax Amount',
                    'State/UT Tax Amount',
                    'Adjusted Against Invoice',
                    'Zoho Payment ID',
                ]);

                $query = Advance::with(['client', 'gstRate', 'invoice'])
                    ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                    ->orderBy('date', 'asc')
                    ->orderBy('id', 'asc');

                if ($type === 'gstr1-11a') {
                    $query->whereBetween('date', [$startDate, $endDate]);
                } else {
                    $query->whereNotNull('invoice_id')
                        ->whereHas('invoice', fn ($q) => $q->whereBetween('invoice_date', [$startDate, $endDate]));
                }

                foreach ($query->get() as $adv) {
                    $gst = (float) ($adv->gst_amount ?? 0);
                    $cgst = round($gst / 2, 2);
                    $sgst = round($gst - $cgst, 2);
                    $taxable = $adv->taxable_amount !== null ? (float) $adv->taxable_amount : (float) $adv->amount;
                    $rate = $adv->gstRate ? (float) $adv->gstRate->rate_percentage : 0.0;

                    fputcsv($out, [
                        $adv->receipt_number ?: 'ADV-' . $adv->id,
                        Carbon::parse($adv->date)->format('d-M-Y'),
                        $adv->customer_name,
                        self::gstStateName($adv->client?->gst_number),
                        number_format($rate, 2, '.', ''),
                        number_format((float) $adv->amount, 2, '.', ''),
                        number_format($taxable, 2, '.', ''),
                        number_format($cgst, 2, '.', ''),
                        number_format($sgst, 2, '.', ''),
                        $adv->invoice?->invoice_number ?? '',
                        $adv->zoho_payment_id ?? '',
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
