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

        $monthlyIncome = Invoice::whereBetween('invoice_date', [$startOfMonth, $endOfMonth])
            ->sum('total_amount');
            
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
        $upcomingBookings = Advance::with('room')
            ->whereNotNull('booking_date')
            ->where('booking_date', '>=', Carbon::today())
            ->orderBy('booking_date', 'asc')
            ->take(5)
            ->get();
        $todayIncome = Invoice::whereDate('invoice_date', Carbon::today())->sum('total_amount');

        return view('dashboard', compact(
            'monthlyIncome',
            'monthlyExpenses',
            'monthlyDrawings',
            'todayIncome',
            'totalClients',
            'recentInvoices',
            'upcomingBookings',
            'occupiedRooms',
            'totalRooms'
        ));
    }
}
