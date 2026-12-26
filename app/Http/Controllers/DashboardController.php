<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\Expense;
use App\Models\Room;
use App\Models\Client;
use App\Models\Advance;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::now()->endOfMonth()->toDateString();

        $monthlyIncome = (float) Invoice::whereBetween('invoice_date', [$startOfMonth, $endOfMonth])
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $monthlyGst = (float) Invoice::whereBetween('invoice_date', [$startOfMonth, $endOfMonth])
            ->sum('gst_amount');
            
        $monthlyExpenses = Expense::whereBetween('date', [$startOfMonth, $endOfMonth])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', true);
            })
            ->sum('amount');

        $monthlyDrawings = Expense::whereBetween('date', [$startOfMonth, $endOfMonth])
            ->whereHas('category', function ($query) {
                $query->where('is_operational', false);
            })
            ->sum('amount');
            
        $totalRooms = Room::count();
        $occupiedRooms = Room::where('status', 'occupied')->count();
        $occupancyRate = $totalRooms > 0 ? ($occupiedRooms / $totalRooms) * 100 : 0;
        
        $totalClients = Client::count();

        $recentInvoices = Invoice::with('client')->latest('invoice_date')->take(5)->get();
        $todayBookings = Advance::with(['rooms', 'room'])
            ->whereDate('booking_date', Carbon::today())
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $upcomingBookings = Advance::with(['rooms', 'room'])
            ->whereNotNull('booking_date')
            ->where('booking_date', '>', Carbon::today())
            ->orderBy('booking_date', 'asc')
            ->take(5)
            ->get();
        $todayIncome = (float) Invoice::whereDate('invoice_date', Carbon::today())
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $todayGst = (float) Invoice::whereDate('invoice_date', Carbon::today())
            ->sum('gst_amount');

        $todayInvoicesCount = Invoice::whereDate('invoice_date', Carbon::today())->count();

        return view('dashboard', compact(
            'monthlyIncome',
            'monthlyGst',
            'monthlyExpenses',
            'monthlyDrawings',
            'todayIncome',
            'todayGst',
            'todayInvoicesCount',
            'totalClients',
            'recentInvoices',
            'todayBookings',
            'upcomingBookings',
            'occupiedRooms',
            'totalRooms'
        ));
    }
}
