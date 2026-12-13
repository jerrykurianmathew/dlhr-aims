<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Account;
use App\Services\ExpenseService;
use App\Services\ZohoBooksService;
use Illuminate\Http\Request;
use Throwable;

class ExpenseController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected ZohoBooksService $zohoBooksService,
    ) {}
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $canViewDrawings = auth()->user()?->canViewDrawings() ?? false;
        $query = Expense::with(['category', 'paymentMethod']);

        if (!$canViewDrawings) {
            $query->whereHas('category', function ($q) {
                $q->where('is_operational', true);
            });
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('expenses.notes', 'like', "%{$search}%")
                  ->orWhere('expenses.utr_number', 'like', "%{$search}%")
                  ->orWhereHas('category', function ($catQuery) use ($search) {
                      $catQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('category_id')) {
            $query->where('expenses.expense_category_id', $request->query('category_id'));
        }

        switch ($sort) {
            case 'category':
                $query->leftJoin('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
                      ->select('expenses.*')
                      ->orderBy('expense_categories.name', $direction);
                break;
            case 'payment_method':
                $query->leftJoin('accounts', 'expenses.payment_method_id', '=', 'accounts.id')
                      ->select('expenses.*')
                      ->orderBy('accounts.name', $direction);
                break;
            case 'notes':
                $query->orderBy('notes', $direction);
                break;
            case 'amount':
                $query->orderBy('amount', $direction);
                break;
            case 'date':
            default:
                $query->orderBy('date', $direction)->orderBy('expenses.id', $direction);
                break;
        }

        $expenses = $query->paginate(20)->withQueryString();
        $categories = $canViewDrawings
            ? ExpenseCategory::all()
            : ExpenseCategory::where('is_operational', true)->get();
        $zohoConfigured = $this->zohoBooksService->isConfigured();
        return view('expenses.index', compact('expenses', 'categories', 'zohoConfigured'));
    }

    public function create()
    {
        $categories = (auth()->user()?->isAdmin() ?? false)
            ? ExpenseCategory::all()
            : ExpenseCategory::where('is_operational', true)->get();
        $accounts = Account::all();
        return view('expenses.create', compact('categories', 'accounts'));
    }

    public function store(Request $request)
    {
        $category = ExpenseCategory::find($request->input('expense_category_id'));
        $isDrawing = $category && !$category->is_operational;

        if ($isDrawing && !(auth()->user()?->isAdmin() ?? false)) {
            abort(403, 'Unauthorized to record non-operational expenses.');
        }

        $validated = $request->validate([
            'date' => 'required|date',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'utr_number' => ($isDrawing ? 'required' : 'nullable') . '|string|max:100',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:2048',
        ], [
            'utr_number.required' => 'Bank UTR / Reference Number is mandatory for Owner Drawings / Personal Withdrawals.',
        ]);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = $request->file('receipt_image')->store('receipts', 'public');
        }

        $this->expenseService->createExpense($validated, $request->user());

        return redirect()->route('expenses.index')->with('success', 'Expense recorded successfully.');
    }

    public function edit(Expense $expense)
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        if (!$isAdmin && $expense->category && !$expense->category->is_operational) {
            abort(403, 'Unauthorized to edit non-operational expenses.');
        }

        $categories = $isAdmin
            ? ExpenseCategory::all()
            : ExpenseCategory::where('is_operational', true)->get();
        $accounts = Account::all();
        return view('expenses.edit', compact('expense', 'categories', 'accounts'));
    }

    public function update(Request $request, Expense $expense)
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $category = ExpenseCategory::find($request->input('expense_category_id'));
        $isDrawing = $category && !$category->is_operational;

        if (!$isAdmin && ($isDrawing || ($expense->category && !$expense->category->is_operational))) {
            abort(403, 'Unauthorized to modify non-operational expenses.');
        }

        $validated = $request->validate([
            'date' => 'required|date',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'utr_number' => ($isDrawing ? 'required' : 'nullable') . '|string|max:100',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:2048',
        ], [
            'utr_number.required' => 'Bank UTR / Reference Number is mandatory for Owner Drawings / Personal Withdrawals.',
        ]);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = $request->file('receipt_image')->store('receipts', 'public');
        }

        $expense->update($validated);

        return redirect()->route('expenses.index')->with('success', 'Expense updated successfully.');
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();
        return redirect()->route('expenses.index')->with('success', 'Expense deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        \App\Models\Expense::whereIn('id', $request->ids)->delete();
        return redirect()->route('expenses.index')->with('success', 'Selected expenses deleted successfully.');
    }

    public function bulkUpdateCategory(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:expenses,id',
            'expense_category_id' => 'required|exists:expense_categories,id',
        ]);

        \App\Models\Expense::whereIn('id', $validated['ids'])
            ->update(['expense_category_id' => $validated['expense_category_id']]);

        return redirect()->back()->with('success', 'Category updated for selected expenses.');
    }

    public function syncZoho(Expense $expense)
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $expense->loadMissing('category');
        if (!$isAdmin && $expense->category && !$expense->category->is_operational) {
            abort(403, 'Unauthorized to sync non-operational expenses.');
        }

        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.']);
        }

        try {
            $this->zohoBooksService->syncExpense($expense);

            return back()->with('success', 'Expense synced to Zoho Books.');
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Zoho Books sync failed: ' . $e->getMessage()]);
        }
    }
}
