<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\Advance;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\RecurringExpense;
use App\Models\Room;
use App\Services\AccountLedgerService;
use App\Services\ZohoBooksService;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
        protected AccountLedgerService $accountLedgerService,
    ) {}

    public function index()
    {
        $user = auth()->user();
        $today = Carbon::today();
        $startOfWeek = $today->copy()->startOfWeek()->toDateString();
        $endOfWeek = $today->copy()->endOfWeek()->toDateString();
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::now()->endOfMonth()->toDateString();
        $startOfYear = Carbon::now()->startOfYear()->toDateString();
        $endOfYear = Carbon::now()->endOfYear()->toDateString();

        $monthlyIncome = (float) Invoice::active()->whereBetween('invoice_date', [$startOfMonth, $endOfMonth])
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $monthlyGst = (float) Invoice::active()->whereBetween('invoice_date', [$startOfMonth, $endOfMonth])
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
        $totalClients = Client::count();

        $recentInvoices = Invoice::with('client')->active()->latest('invoice_date')->take(5)->get();

        $unpaidInvoices = Invoice::with('client')
            ->active()
            ->where('balance_due', '>', 0.009)
            ->orderBy('invoice_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $openReceivablesTotal = round((float) $unpaidInvoices->sum('balance_due'), 2);

        $currentMonth = $today->format('Y-m');
        $dueRecurringExpenses = RecurringExpense::with(['category', 'paymentMethod'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('last_logged_month')->orWhere('last_logged_month', '!=', $currentMonth))
            ->when(!($user?->isAdmin() ?? false), fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('is_operational', true)))
            ->orderBy('day_of_month')
            ->get();

        $todayBookings = Advance::with(['rooms', 'room', 'client'])
            ->whereDate('booking_date', $today)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $upcomingBookings = Advance::with(['rooms', 'room', 'client'])
            ->whereNotNull('booking_date')
            ->where('booking_date', '>', $today)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->orderBy('booking_date', 'asc')
            ->take(5)
            ->get();

        $todayIncome = (float) Invoice::active()->whereDate('invoice_date', $today)
            ->selectRaw('COALESCE(SUM(taxable_amount + COALESCE(adjustment, 0)), 0) as revenue')
            ->value('revenue');

        $todayGst = (float) Invoice::active()->whereDate('invoice_date', $today)->sum('gst_amount');
        $todayInvoicesCount = Invoice::active()->whereDate('invoice_date', $today)->count();

        // Live Occupancy Strip derived from booking dates (active/consumed advances + invoices)
        $todayStr = $today->toDateString();
        $arrivalsToday = Advance::whereDate('booking_date', $todayStr)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->count();
        $departuresToday = Advance::whereDate('check_out_date', $todayStr)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->count()
            + Invoice::active()->whereDate('check_out_date', $todayStr)
                ->whereDoesntHave('advances', fn ($q) => $q->whereDate('advances.check_out_date', $todayStr))
                ->count();

        $inHouseRoomIds = Advance::with(['rooms:id', 'room:id'])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereNotNull('booking_date')
            ->whereDate('booking_date', '<=', $todayStr)
            ->where(function ($q) use ($todayStr) {
                $q->where(fn ($i) => $i->whereNotNull('check_out_date')->whereDate('check_out_date', '>', $todayStr))
                    ->orWhere(fn ($i) => $i->whereNull('check_out_date')->whereDate('booking_date', '=', $todayStr));
            })
            ->get()
            ->flatMap(fn (Advance $a) => $a->rooms->pluck('id')->isNotEmpty() ? $a->rooms->pluck('id') : ($a->room_id ? [$a->room_id] : []))
            ->unique()
            ->values();

        $liveOccupancy = [
            'arrivals_today' => $arrivalsToday,
            'departures_today' => $departuresToday,
            'in_house_rooms' => $inHouseRoomIds->count(),
            'available_today' => max(0, $totalRooms - $inHouseRoomIds->count()),
        ];

        // Day book (cash & bank entries, visible to Admin / CA)
        $dayBookEntries = collect();
        $dayBookClosing = 0.0;
        $dayBookSummary = ['Today' => 0.0, 'This week' => 0.0, 'This month' => 0.0, 'This year' => 0.0];
        $accountBalances = collect();

        if ($user?->canViewTotals()) {
            $canViewDrawings = $user->canViewDrawings();
            $accountBalances = $this->accountLedgerService->getAccountBalances(null, $canViewDrawings);
            $dayBookEntries = $this->buildDayBookEntries($startOfMonth, $endOfMonth, $canViewDrawings);

            $running = 0.0;
            $chronological = $dayBookEntries->sortBy([['date', 'asc'], ['sort_id', 'asc']])
                ->values()
                ->map(function (array $entry) use (&$running): array {
                    $running = round($running + $entry['in'] - $entry['out'], 2);
                    $entry['balance'] = $running;

                    return $entry;
                });
            $dayBookClosing = $running;
            $dayBookEntries = $chronological->reverse()->values();

            $dayBookSummary = [
                'Today' => $this->netCashForRange($today->toDateString(), $today->toDateString(), $canViewDrawings),
                'This week' => $this->netCashForRange($startOfWeek, $endOfWeek, $canViewDrawings),
                'This month' => $dayBookClosing,
                'This year' => $this->netCashForRange($startOfYear, $endOfYear, $canViewDrawings),
            ];
        }

        // Zoho sync health badge counts
        $zohoSyncIssues = [
            'configured' => $this->zohoBooksService->isConfigured(),
            'invoices' => 0,
            'advances' => 0,
            'expenses' => 0,
            'total' => 0,
        ];
        if ($zohoSyncIssues['configured']) {
            $syncStartDate = $this->zohoBooksService->getSyncStartDate();
            $zohoSyncIssues['invoices'] = Invoice::active()->whereDate('invoice_date', '>=', $syncStartDate)
                ->where(function ($q) {
                    $q->whereNotNull('zoho_sync_error')
                        ->orWhereNull('zoho_invoice_id');
                })->count();
            $zohoSyncIssues['advances'] = Advance::whereDate('date', '>=', $syncStartDate)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
                })->where(function ($q) {
                    $q->whereNotNull('zoho_sync_error')
                        ->orWhereNull('zoho_payment_id');
                })->count();
            $zohoSyncIssues['expenses'] = Expense::whereDate('date', '>=', $syncStartDate)
                ->where(function ($q) {
                    $q->whereNotNull('zoho_sync_error')
                        ->orWhereNull('zoho_expense_id');
                })->count();
            $zohoSyncIssues['total'] = $zohoSyncIssues['invoices'] + $zohoSyncIssues['advances'] + $zohoSyncIssues['expenses'];
        }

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
            'unpaidInvoices',
            'openReceivablesTotal',
            'dueRecurringExpenses',
            'accountBalances',
            'todayBookings',
            'upcomingBookings',
            'occupiedRooms',
            'totalRooms',
            'dayBookEntries',
            'dayBookClosing',
            'dayBookSummary',
            'zohoSyncIssues',
            'liveOccupancy'
        ));
    }

    /**
     * Build chronological cash/bank inflows & outflows for the Day book view.
     */
    private function buildDayBookEntries(string $startDate, string $endDate, bool $includeDrawings)
    {
        $entries = collect();

        $advances = Advance::with('paymentMethod')
            ->whereBetween('date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->get();
        foreach ($advances as $adv) {
            $entries->push([
                'date' => $adv->date,
                'sort_id' => 100000 + $adv->id,
                'label' => ($adv->receipt_number ?: 'ADV-' . $adv->id) . ' · ' . $adv->customer_name,
                'category' => 'Advance',
                'method' => $adv->paymentMethod?->name ?? '-',
                'in' => round((float) $adv->amount, 2),
                'out' => 0.0,
                'url' => route('advances.edit', $adv),
            ]);
        }

        $invoices = Invoice::with('client')
            ->active()
            ->whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$startDate, $endDate])
            ->where(function ($q) {
                $q->where('payment_amount', '>', 0)->orWhere('split_payment_amount', '>', 0);
            })
            ->get();
        foreach ($invoices as $inv) {
            $collected = round((float) ($inv->payment_amount ?? 0) + (float) ($inv->split_payment_amount ?? 0), 2);
            if ($collected > 0) {
                $entries->push([
                    'date' => $inv->payment_date ?: $inv->invoice_date,
                    'sort_id' => 200000 + $inv->id,
                    'label' => $inv->invoice_number . ' · ' . $inv->client_display_name,
                    'category' => 'Invoice',
                    'method' => 'Checkout',
                    'in' => $collected,
                    'out' => 0.0,
                    'url' => route('invoices.show', $inv),
                ]);
            }
        }

        $subPayments = InvoicePayment::with(['invoice.client', 'account'])
            ->whereHas('invoice', fn ($q) => $q->active())
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->get();
        foreach ($subPayments as $pay) {
            $entries->push([
                'date' => $pay->payment_date,
                'sort_id' => 300000 + $pay->id,
                'label' => ($pay->invoice?->invoice_number ?? 'Invoice') . ' payment' . ($pay->notes ? " ({$pay->notes})" : ''),
                'category' => 'Payment',
                'method' => $pay->account?->name ?? '-',
                'in' => round((float) $pay->amount, 2),
                'out' => 0.0,
                'url' => $pay->invoice ? route('invoices.show', $pay->invoice) : '#',
            ]);
        }

        $expenses = Expense::with(['category', 'paymentMethod'])
            ->whereBetween('date', [$startDate, $endDate])
            ->when(!$includeDrawings, fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('is_operational', true)))
            ->get();
        foreach ($expenses as $exp) {
            $entries->push([
                'date' => $exp->date,
                'sort_id' => 400000 + $exp->id,
                'label' => ($exp->category?->name ?? 'Expense') . ($exp->notes ? ' · ' . $exp->notes : ''),
                'category' => ($exp->category && !$exp->category->is_operational) ? 'Drawing' : 'Expense',
                'method' => $exp->paymentMethod?->name ?? '-',
                'in' => 0.0,
                'out' => round((float) $exp->amount, 2),
                'url' => route('expenses.index'),
            ]);
        }

        $transfers = AccountTransfer::with(['fromAccount', 'toAccount'])
            ->whereBetween('date', [$startDate, $endDate])
            ->get();
        foreach ($transfers as $tr) {
            $entries->push([
                'date' => $tr->date,
                'sort_id' => 500000 + $tr->id,
                'label' => 'Transfer: ' . ($tr->fromAccount?->name ?? '-') . ' -> ' . ($tr->toAccount?->name ?? '-') . ($tr->notes ? ' · ' . $tr->notes : ''),
                'category' => 'Contra',
                'method' => $tr->reference_number ?: 'Internal',
                'in' => 0.0,
                'out' => 0.0,
                'url' => route('account-transfers.index'),
            ]);
        }

        return $entries;
    }

    private function netCashForRange(string $startDate, string $endDate, bool $includeDrawings): float
    {
        $adv = (float) Advance::whereBetween('date', [$startDate, $endDate])
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->sum('amount');

        $inv = (float) Invoice::active()->whereRaw('COALESCE(payment_date, invoice_date) BETWEEN ? AND ?', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(COALESCE(payment_amount, 0) + COALESCE(split_payment_amount, 0)), 0) as total')
            ->value('total');

        $sub = (float) InvoicePayment::whereBetween('payment_date', [$startDate, $endDate])
            ->whereHas('invoice', fn ($q) => $q->active())
            ->sum('amount');

        $exp = (float) Expense::whereBetween('date', [$startDate, $endDate])
            ->when(!$includeDrawings, fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('is_operational', true)))
            ->sum('amount');

        return round(($adv + $inv + $sub) - $exp, 2);
    }
}
