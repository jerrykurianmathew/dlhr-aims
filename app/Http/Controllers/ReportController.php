<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\PeriodLockService;
use App\Services\ReportService;
use App\Support\IndianMoney;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
    ) {}

    public static function gstStateName(?string $gstin): string
    {
        return IndianMoney::gstStateName($gstin);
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

        $gstData = $this->reportService->getGstFilingData($startDate, $endDate);
        $hospitalityKpis = $this->reportService->getHospitalityKpis($startDate, $endDate);
        $monthlyTrend = $this->reportService->getMonthlyTrend($endDate, 6);
        $periodLockDate = app(PeriodLockService::class)->getLockDate();

        // Combined GST Summary (B2B vs B2C, active invoices only)
        $gstSummary = InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('gst_rates', 'gst_rates.id', '=', 'invoice_items.gst_rate_id')
            ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('invoices.invoice_date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'))
            ->selectRaw("
                gst_rates.rate_percentage,
                CASE WHEN clients.gst_number IS NOT NULL AND clients.gst_number != '' THEN 'B2B' ELSE 'B2C' END as sale_type,
                SUM(invoice_items.amount) as taxable_value,
                SUM(invoice_items.cgst) as cgst,
                SUM(invoice_items.sgst) as sgst,
                SUM(invoice_items.total) as total_value
            ")
            ->groupBy('gst_rates.id', 'gst_rates.rate_percentage', 'sale_type')
            ->orderBy('sale_type')
            ->orderBy('gst_rates.rate_percentage')
            ->get();

        $channelBreakdown = Invoice::active()->whereBetween('invoice_date', [$startDate, $endDate])
            ->selectRaw("COALESCE(NULLIF(source, ''), 'Unspecified') as channel, COUNT(*) as invoice_count, SUM(taxable_amount + COALESCE(adjustment, 0)) as revenue, SUM(total_amount) as gross_total")
            ->groupBy('channel')
            ->orderByDesc('revenue')
            ->get();

        return view('reports.index', array_merge($summary, $gstData, compact(
            'gstSummary',
            'channelBreakdown',
            'hospitalityKpis',
            'monthlyTrend',
            'periodLockDate',
        )));
    }

    public function exportCsv(Request $request, string $type): StreamedResponse
    {
        $periodData = $this->resolvePeriod($request);
        $startDate = $periodData['startDate'];
        $endDate = $periodData['endDate'];
        $canViewDrawings = auth()->user()?->canViewDrawings() ?? false;
        $csv = $this->generateCsvString($type, $startDate, $endDate, $canViewDrawings);
        $filename = "DLHR_{$type}_{$startDate}_to_{$endDate}.csv";

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCaPack(Request $request): BinaryFileResponse
    {
        $periodData = $this->resolvePeriod($request);
        $startDate = $periodData['startDate'];
        $endDate = $periodData['endDate'];
        $canViewDrawings = auth()->user()?->canViewDrawings() ?? false;
        $gstData = $this->reportService->getGstFilingData($startDate, $endDate);

        $files = [
            "01_GSTR3B_Table_3_1_Summary_{$startDate}_to_{$endDate}.csv" => 'gstr3b-summary',
            "02_GSTR1_Table_4A_B2B_{$startDate}_to_{$endDate}.csv" => 'gstr1-b2b',
            "03_GSTR1_Table_7_B2C_{$startDate}_to_{$endDate}.csv" => 'gstr1-b2c',
            "04_GSTR1_Table_12_HSN_SAC_B2B_B2C_{$startDate}_to_{$endDate}.csv" => 'gstr1-hsn',
            "05_GSTR1_Table_11A_Advances_Received_{$startDate}_to_{$endDate}.csv" => 'gstr1-11a',
            "06_GSTR1_Table_11B_Advances_Adjusted_{$startDate}_to_{$endDate}.csv" => 'gstr1-11b',
            "07_GSTR1_Table_13_Documents_Issued_{$startDate}_to_{$endDate}.csv" => 'gstr1-docs',
            "08_Full_Sales_Register_{$startDate}_to_{$endDate}.csv" => 'sales-register',
            "09_Advance_Roll_Forward_{$startDate}_to_{$endDate}.csv" => 'advance-rollforward',
            "10_Operational_Expenses_{$startDate}_to_{$endDate}.csv" => 'operational-expenses',
        ];

        if ($canViewDrawings) {
            $files["11_Proprietor_Drawings_Ledger_{$startDate}_to_{$endDate}.csv"] = 'drawings-ledger';
        }
        $files["12_GSTR3B_Table_4_Input_Tax_Credit_ITC_{$startDate}_to_{$endDate}.csv"] = 'gstr3b-itc';

        $tmpFile = tempnam(sys_get_temp_dir(), 'dlhr_ca_pack_');
        if ($tmpFile === false) {
            abort(500, 'Could not create temporary file for CA export pack.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            abort(500, 'Could not open ZIP archive for CA export pack.');
        }

        foreach ($files as $entryName => $type) {
            $zip->addFromString($entryName, $this->generateCsvString($type, $startDate, $endDate, $canViewDrawings, $gstData));
        }

        $zip->close();

        $downloadName = "DLHR_CA_GST_Pack_{$startDate}_to_{$endDate}.zip";

        return response()->download($tmpFile, $downloadName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>|null  $gstData
     */
    private function generateCsvString(
        string $type,
        string $startDate,
        string $endDate,
        bool $canViewDrawings,
        ?array $gstData = null,
    ): string {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            abort(500, 'Could not allocate CSV stream.');
        }

        $needsGst = in_array($type, [
            'gstr3b-summary',
            'gstr3b-itc',
            'gstr1-b2b',
            'gstr1-b2c',
            'gstr1-hsn',
            'gstr1-11a',
            'gstr1-11b',
            'gstr1-docs',
            'sales-register',
            'advance-rollforward',
        ], true);

        if ($needsGst && $gstData === null) {
            $gstData = $this->reportService->getGstFilingData($startDate, $endDate);
        }

        if ($type === 'gstr3b-summary') {
            $s = $gstData['gstr3bSummary'];
            fputcsv($stream, [
                'GSTR-3B Table / Line Item',
                'Taxable Value (INR)',
                'Integrated Tax / IGST (INR)',
                'Central Tax / CGST (INR)',
                'State/UT Tax / SGST (INR)',
                'Total Tax (INR)',
            ]);

            foreach ([
                ['3.1(a) Outward Taxable Invoices (B2B + B2C)', $s['invoices_taxable']],
                ['Add: Table 11A Advances Received (Gross in Period)', $s['advances_11a']],
                ['Less: Table 11B Advances Adjusted on Invoices', $s['advances_11b']],
                ['Net GSTR-3B Table 3.1(a) Output Tax Payable', $s['net_3_1_a']],
            ] as [$label, $row]) {
                fputcsv($stream, [
                    $label,
                    number_format((float) $row['taxable'], 2, '.', ''),
                    number_format((float) $row['igst'], 2, '.', ''),
                    number_format((float) $row['cgst'], 2, '.', ''),
                    number_format((float) $row['sgst'], 2, '.', ''),
                    number_format((float) $row['total_tax'], 2, '.', ''),
                ]);
            }

            fputcsv($stream, [
                '3.1(c) Other Outward Supplies (Nil-Rated / Exempt)',
                number_format((float) $s['nil_exempt_3_1_c'], 2, '.', ''),
                '0.00',
                '0.00',
                '0.00',
                '0.00',
            ]);

            if (isset($s['itc_4_a'])) {
                fputcsv($stream, [
                    'Less: Table 4(A) Eligible Input Tax Credit (ITC)',
                    number_format((float) $s['itc_4_a']['taxable'], 2, '.', ''),
                    number_format((float) $s['itc_4_a']['igst'], 2, '.', ''),
                    number_format((float) $s['itc_4_a']['cgst'], 2, '.', ''),
                    number_format((float) $s['itc_4_a']['sgst'], 2, '.', ''),
                    number_format((float) $s['itc_4_a']['total_tax'], 2, '.', ''),
                ]);
                fputcsv($stream, [
                    'Estimated Net GST Payable in Cash',
                    number_format((float) $s['net_cash_payable']['taxable'], 2, '.', ''),
                    number_format((float) $s['net_cash_payable']['igst'], 2, '.', ''),
                    number_format((float) $s['net_cash_payable']['cgst'], 2, '.', ''),
                    number_format((float) $s['net_cash_payable']['sgst'], 2, '.', ''),
                    number_format((float) $s['net_cash_payable']['total_tax'], 2, '.', ''),
                ]);
            }
        } elseif ($type === 'gstr3b-itc') {
            fputcsv($stream, [
                'Date',
                'Vendor Name',
                'Vendor GSTIN',
                'Vendor Bill No',
                'Category',
                'Place Of Supply',
                'Gross Bill (INR)',
                'Taxable Value (INR)',
                'Integrated Tax / IGST (INR)',
                'Central Tax / CGST (INR)',
                'State/UT Tax / SGST (INR)',
                'Total ITC (INR)',
                'GSTIN Status',
            ]);

            foreach ($gstData['itcSummary']['items'] as $item) {
                fputcsv($stream, [
                    Carbon::parse($item->date)->format('d-M-Y'),
                    $item->vendor_name,
                    $item->vendor_gstin,
                    $item->invoice_reference,
                    $item->category_name,
                    $item->place_of_supply,
                    number_format((float) $item->gross_amount, 2, '.', ''),
                    number_format((float) $item->taxable_value, 2, '.', ''),
                    number_format((float) $item->igst, 2, '.', ''),
                    number_format((float) $item->cgst, 2, '.', ''),
                    number_format((float) $item->sgst, 2, '.', ''),
                    number_format((float) $item->total_tax, 2, '.', ''),
                    $item->missing_gstin ? 'Missing GSTIN' : 'OK',
                ]);
            }
        } elseif ($type === 'gstr1-b2b') {
            fputcsv($stream, [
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

            foreach ($gstData['gstr1B2b'] as $r) {
                fputcsv($stream, [
                    $r->gst_number,
                    $r->recipient_name,
                    $r->invoice_number,
                    Carbon::parse($r->invoice_date)->format('d-M-Y'),
                    number_format((float) $r->invoice_value, 2, '.', ''),
                    $r->place_of_supply,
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
            fputcsv($stream, [
                'Type',
                'Place Of Supply',
                'Rate',
                'Taxable Value',
                'Central Tax Amount',
                'State/UT Tax Amount',
                'Cess Amount',
            ]);

            foreach ($gstData['gstr1B2c'] as $r) {
                fputcsv($stream, [
                    'OE',
                    $r->place_of_supply,
                    number_format((float) $r->rate_percentage, 2, '.', ''),
                    number_format((float) $r->taxable_value, 2, '.', ''),
                    number_format((float) $r->cgst, 2, '.', ''),
                    number_format((float) $r->sgst, 2, '.', ''),
                    '0.00',
                ]);
            }
        } elseif ($type === 'gstr1-hsn') {
            fputcsv($stream, [
                'Supply Type',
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

            foreach ($gstData['gstr1Hsn'] as $r) {
                fputcsv($stream, [
                    $r->supply_type,
                    $r->sac_code,
                    $r->description,
                    $r->uqc,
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
            fputcsv($stream, [
                'Voucher No',
                'Receipt Date',
                'Customer / Client',
                'Place Of Supply',
                'Scope',
                'Rate',
                'Gross Advance (INR)',
                'Taxable Value',
                'Integrated Tax Amount',
                'Central Tax Amount',
                'State/UT Tax Amount',
                'Adjusted Against Invoice',
                'Zoho Payment ID',
            ]);

            $rows = $type === 'gstr1-11a' ? $gstData['gstr1Advances11a'] : $gstData['gstr1Advances11b'];
            foreach ($rows as $adv) {
                fputcsv($stream, [
                    $adv->receipt_number ?: 'ADV-' . $adv->id,
                    Carbon::parse($adv->date)->format('d-M-Y'),
                    $adv->customer_name,
                    $adv->place_of_supply,
                    $adv->period_scope,
                    number_format((float) $adv->rate_percentage, 2, '.', ''),
                    number_format((float) $adv->amount, 2, '.', ''),
                    number_format((float) $adv->taxable_value, 2, '.', ''),
                    number_format((float) $adv->igst, 2, '.', ''),
                    number_format((float) $adv->cgst, 2, '.', ''),
                    number_format((float) $adv->sgst, 2, '.', ''),
                    $adv->invoice?->invoice_number ?? '',
                    $adv->zoho_payment_id ?? '',
                ]);
            }
        } elseif ($type === 'gstr1-docs') {
            fputcsv($stream, [
                'Nature of Document',
                'Sr. No. From',
                'Sr. No. To',
                'Total Number',
                'Cancelled',
                'Net Issued',
                'Sequence Gaps / Notes',
            ]);

            foreach ($gstData['gstr1Documents'] as $doc) {
                $notes = !empty($doc->sequence_gaps)
                    ? 'Missing serial(s): ' . implode(', ', $doc->sequence_gaps)
                    : '';
                fputcsv($stream, [
                    $doc->nature,
                    $doc->from_serial,
                    $doc->to_serial,
                    $doc->total_count,
                    $doc->cancelled_count,
                    $doc->net_issued,
                    $notes,
                ]);

                if (!empty($doc->sub_ranges) && count($doc->sub_ranges) > 1) {
                    foreach (array_values($doc->sub_ranges) as $idx => $range) {
                        fputcsv($stream, [
                            $doc->nature . ' (Sub-Range ' . ($idx + 1) . ')',
                            $range->from_serial,
                            $range->to_serial,
                            $range->total_count,
                            $range->cancelled_count,
                            $range->net_issued,
                            'Continuous sub-range for GSTR-1 Table 13',
                        ]);
                    }
                }
            }
        } elseif ($type === 'sales-register') {
            fputcsv($stream, [
                'Invoice Number',
                'Invoice Date',
                'Status',
                'Check-in Date',
                'Check-out Date',
                'Supply Type',
                'Client / Guest',
                'Client GSTIN',
                'Place Of Supply',
                'Rooms / Items',
                'Nights / Qty',
                'Booking Source',
                'Taxable Value (INR)',
                'IGST (INR)',
                'CGST (INR)',
                'SGST (INR)',
                'Total GST (INR)',
                'Adjustment (INR)',
                'Grand Total (INR)',
                'Advance Applied (INR)',
                'Initial + Split Payment (INR)',
                'Subsequent Payments (INR)',
                'Balance Due (INR)',
                'Zoho Invoice ID',
            ]);

            foreach ($gstData['salesRegister'] as $inv) {
                $gstin = trim((string) ($inv->client?->gst_number ?? ''));
                $supplyType = $gstin !== '' ? 'B2B' : 'B2C';
                $rooms = $inv->items
                    ->map(fn ($i) => $i->isAddon() ? ($i->description ?: 'Add-on') : $i->room?->room_number)
                    ->filter()
                    ->unique()
                    ->implode(', ');
                $nights = (int) $inv->items->sum('nights');
                $igst = round((float) ($inv->igst_amount ?? 0), 2);
                $totalGst = round((float) $inv->gst_amount, 2);
                $cgst = round((float) $inv->items->sum('cgst'), 2);
                $sgst = round((float) $inv->items->sum('sgst'), 2);
                $initialAndSplit = round((float) ($inv->payment_amount ?? 0) + (float) ($inv->split_payment_amount ?? 0), 2);
                $subsequent = round((float) $inv->payments->sum('amount'), 2);

                fputcsv($stream, [
                    $inv->invoice_number,
                    Carbon::parse($inv->invoice_date)->format('d-M-Y'),
                    $inv->isCancelled() ? 'Cancelled' : 'Active',
                    $inv->check_in_date ? Carbon::parse($inv->check_in_date)->format('d-M-Y') : '',
                    $inv->check_out_date ? Carbon::parse($inv->check_out_date)->format('d-M-Y') : '',
                    $supplyType,
                    $inv->client_display_name,
                    $gstin,
                    IndianMoney::gstStateName($gstin),
                    $rooms,
                    $nights,
                    $inv->source ?? '',
                    number_format((float) $inv->taxable_amount, 2, '.', ''),
                    number_format($igst, 2, '.', ''),
                    number_format($cgst, 2, '.', ''),
                    number_format($sgst, 2, '.', ''),
                    number_format($totalGst, 2, '.', ''),
                    number_format((float) ($inv->adjustment ?? 0), 2, '.', ''),
                    number_format((float) $inv->total_amount, 2, '.', ''),
                    number_format((float) ($inv->advance_paid ?? 0), 2, '.', ''),
                    number_format($initialAndSplit, 2, '.', ''),
                    number_format($subsequent, 2, '.', ''),
                    number_format((float) $inv->balance_due, 2, '.', ''),
                    $inv->zoho_invoice_id ?? '',
                ]);
            }
        } elseif ($type === 'advance-rollforward') {
            $rf = $gstData['advanceRollForward'];
            fputcsv($stream, ['Advance Roll-Forward Metric', 'Count', 'Amount (INR)']);
            fputcsv($stream, ['Opening Unadjusted Advances', $rf['opening_count'], number_format((float) $rf['opening_total'], 2, '.', '')]);
            fputcsv($stream, ['Add: Advances Received in Period (11A)', $rf['received_count'], number_format((float) $rf['received_total'], 2, '.', '')]);
            fputcsv($stream, ['Less: Advances Adjusted on Invoices (11B)', $rf['adjusted_count'], number_format((float) $rf['adjusted_total'], 2, '.', '')]);
            fputcsv($stream, ['Less: Prior-Period Advances Cancelled', $rf['prior_cancelled_count'], number_format((float) $rf['prior_cancelled_total'], 2, '.', '')]);
            fputcsv($stream, ['Closing Unadjusted Advances', $rf['closing_count'], number_format((float) $rf['closing_total'], 2, '.', '')]);
            fputcsv($stream, ['Info: Same-Period Cancelled Advances (excl. above)', $rf['same_period_cancelled_count'], number_format((float) $rf['same_period_cancelled_total'], 2, '.', '')]);
            fputcsv($stream, []);
            fputcsv($stream, ['Open Voucher No', 'Receipt Date', 'Customer / Client', 'Rooms', 'Booking Date', 'Gross Amount (INR)', 'GST Included (INR)', 'Zoho Payment ID']);

            foreach ($rf['closing_list'] as $adv) {
                fputcsv($stream, [
                    $adv->receipt_number ?: 'ADV-' . $adv->id,
                    Carbon::parse($adv->date)->format('d-M-Y'),
                    $adv->customer_name,
                    $adv->roomNumbersLabel(),
                    $adv->booking_date ? Carbon::parse($adv->booking_date)->format('d-M-Y') : '',
                    number_format((float) $adv->amount, 2, '.', ''),
                    number_format((float) ($adv->gst_amount ?? 0), 2, '.', ''),
                    $adv->zoho_payment_id ?? '',
                ]);
            }
        } elseif ($type === 'drawings-ledger') {
            if (!$canViewDrawings) {
                fclose($stream);
                abort(403);
            }
            fputcsv($stream, [
                'Date',
                'Category',
                'Description / Notes',
                'Payment Method',
                'Bank UTR / Reference',
                'Amount (INR)',
            ]);

            $rows = Expense::with(['category', 'paymentMethod'])
                ->whereBetween('date', [$startDate, $endDate])
                ->whereHas('category', fn ($q) => $q->where('is_operational', false))
                ->orderBy('date', 'asc')
                ->get();

            foreach ($rows as $r) {
                fputcsv($stream, [
                    $r->date,
                    $r->category->name ?? 'Owner Drawings',
                    $r->notes ?? '',
                    $r->paymentMethod->name ?? '',
                    $r->utr_number ?? '',
                    number_format((float) $r->amount, 2, '.', ''),
                ]);
            }
        } elseif ($type === 'operational-expenses') {
            fputcsv($stream, [
                'Date',
                'Category',
                'Vendor Name',
                'Vendor GSTIN',
                'Vendor Bill No',
                'Description / Notes',
                'Payment Method',
                'Bank UTR / Reference',
                'Input GST (INR)',
                'Amount (INR)',
            ]);

            $rows = Expense::with(['category', 'paymentMethod'])
                ->whereBetween('date', [$startDate, $endDate])
                ->whereHas('category', fn ($q) => $q->where('is_operational', true))
                ->orderBy('date', 'asc')
                ->get();

            foreach ($rows as $r) {
                fputcsv($stream, [
                    $r->date,
                    $r->category->name ?? '',
                    $r->vendor_name ?? '',
                    $r->vendor_gstin ?? '',
                    $r->invoice_reference ?? '',
                    $r->notes ?? '',
                    $r->paymentMethod->name ?? '',
                    $r->utr_number ?? '',
                    number_format((float) ($r->gst_amount ?? 0), 2, '.', ''),
                    number_format((float) $r->amount, 2, '.', ''),
                ]);
            }
        } else {
            fclose($stream);
            abort(404, 'Unknown report export type.');
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }
}
