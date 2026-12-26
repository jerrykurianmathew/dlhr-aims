<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\RecurringExpense;
use App\Services\ExpenseService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RecurringExpenseController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService,
    ) {}

    public function index()
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $currentMonth = Carbon::now()->format('Y-m');

        $recurringExpenses = RecurringExpense::with(['category', 'paymentMethod'])
            ->when(!$isAdmin, fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('is_operational', true)))
            ->orderBy('day_of_month')
            ->orderBy('name')
            ->get();

        $categories = $isAdmin
            ? ExpenseCategory::orderBy('name')->get()
            : ExpenseCategory::where('is_operational', true)->orderBy('name')->get();
        $accounts = Account::orderBy('name')->get();

        return view('expenses.recurring', compact('recurringExpenses', 'categories', 'accounts', 'currentMonth'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'day_of_month' => 'required|integer|min:1|max:28',
            'notes' => 'nullable|string|max:500',
        ]);

        $category = ExpenseCategory::findOrFail($validated['expense_category_id']);
        if (!(auth()->user()?->isAdmin() ?? false) && !$category->is_operational) {
            abort(403, 'Unauthorized to create non-operational recurring expenses.');
        }

        RecurringExpense::create(array_merge($validated, ['is_active' => true]));

        return back()->with('success', 'Recurring expense template added.');
    }

    public function logNow(Request $request, RecurringExpense $recurringExpense)
    {
        $recurringExpense->loadMissing('category');
        if (!(auth()->user()?->isAdmin() ?? false) && $recurringExpense->category && !$recurringExpense->category->is_operational) {
            abort(403, 'Unauthorized to log non-operational expenses.');
        }

        $month = (string) $request->input('month', Carbon::now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::now()->format('Y-m');
        }

        $date = Carbon::createFromFormat('Y-m', $month)
            ->day(min(28, max(1, (int) $recurringExpense->day_of_month)))
            ->toDateString();

        $this->expenseService->createExpense([
            'date' => $date,
            'expense_category_id' => $recurringExpense->expense_category_id,
            'amount' => (float) $recurringExpense->amount,
            'payment_method_id' => $recurringExpense->payment_method_id,
            'notes' => trim($recurringExpense->name . ($recurringExpense->notes ? ' — ' . $recurringExpense->notes : '')),
        ], $request->user());

        $recurringExpense->update(['last_logged_month' => $month]);

        return back()->with('success', "Logged '{$recurringExpense->name}' (₹" . number_format((float) $recurringExpense->amount, 2) . ") for {$date}.");
    }

    public function destroy(RecurringExpense $recurringExpense)
    {
        $recurringExpense->delete();

        return back()->with('success', 'Recurring expense template deleted.');
    }
}
