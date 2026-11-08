<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\Expense;
use App\Models\Advance;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $period = $request->query('period', 'monthly');
        $refDate = $request->query('ref_date', Carbon::today()->toDateString());
        
        $start = null;
        $end = null;
        $label = '';
        
        $ref = Carbon::parse($refDate);
        
        switch ($period) {
            case 'daily':
                $start = $ref->copy()->startOfDay();
                $end = $ref->copy()->endOfDay();
                $label = $start->format('d M Y');
                break;
            case 'weekly':
                $start = $ref->copy()->startOfWeek();
                $end = $ref->copy()->endOfWeek();
                $label = $start->format('d M') . ' - ' . $end->format('d M Y');
                break;
            case 'yearly':
                $start = $ref->copy()->startOfYear();
                $end = $ref->copy()->endOfYear();
                $label = $start->format('Y');
                break;
            case 'custom':
                $start = Carbon::parse($request->query('start_date', Carbon::today()->toDateString()))->startOfDay();
                $end = Carbon::parse($request->query('end_date', Carbon::today()->toDateString()))->endOfDay();
                $label = $start->format('d M Y') . ' - ' . $end->format('d M Y');
                break;
            case 'monthly':
            default:
                $period = 'monthly';
                $start = $ref->copy()->startOfMonth();
                $end = $ref->copy()->endOfMonth();
                $label = $start->format('F Y');
                break;
        }
        
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        
        $prevDate = null;
        $nextDate = null;
        switch ($period) {
            case 'daily':
                $prevDate = $ref->copy()->subDay()->toDateString();
                $nextDate = $ref->copy()->addDay()->toDateString();
                break;
            case 'weekly':
                $prevDate = $ref->copy()->subWeek()->toDateString();
                $nextDate = $ref->copy()->addWeek()->toDateString();
                break;
            case 'monthly':
                $prevDate = $ref->copy()->subMonthsNoOverflow(1)->startOfMonth()->toDateString();
                $nextDate = $ref->copy()->addMonthsNoOverflow(1)->startOfMonth()->toDateString();
                break;
            case 'yearly':
                $prevDate = $ref->copy()->subYear()->toDateString();
                $nextDate = $ref->copy()->addYear()->toDateString();
                break;
        }
        $totalIncome = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->sum('total_amount'); // assuming total_amount is stored, or we calculate it

        $totalAdvances = Advance::whereBetween('date', [$startDate, $endDate])
            ->sum('amount');

        $totalExpenses = Expense::whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', true);
            })
            ->sum('amount');

        $totalDrawings = Expense::whereBetween('date', [$startDate, $endDate])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->sum('amount');

        $netIncome = ($totalIncome + $totalAdvances) - $totalExpenses;

        // GST Summary for CA (B2B vs B2C breakdown and Rate-wise breakdown)
        $gstSummary = \App\Models\InvoiceItem::join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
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

        return view('reports.index', compact(
            'period', 'refDate', 'label', 'prevDate', 'nextDate',
            'startDate', 'endDate', 'totalIncome', 'totalAdvances', 'totalExpenses', 'totalDrawings', 'netIncome', 'gstSummary'
        ));
    }
}
