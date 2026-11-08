<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Account;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Expense::with(['category', 'paymentMethod']);

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('expenses.notes', 'like', "%{$search}%")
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
        $categories = ExpenseCategory::all();
        return view('expenses.index', compact('expenses', 'categories'));
    }

    public function create()
    {
        $categories = ExpenseCategory::all();
        $accounts = Account::all();
        return view('expenses.create', compact('categories', 'accounts'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:2048',
        ]);

        if ($request->hasFile('receipt_image')) {
            $validated['receipt_image'] = $request->file('receipt_image')->store('receipts', 'public');
        }

        Expense::create($validated);

        return redirect()->route('expenses.index')->with('success', 'Expense recorded successfully.');
    }

    public function edit(Expense $expense)
    {
        $categories = ExpenseCategory::all();
        $accounts = Account::all();
        return view('expenses.edit', compact('expense', 'categories', 'accounts'));
    }

    public function update(Request $request, Expense $expense)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'notes' => 'nullable|string',
            'receipt_image' => 'nullable|image|max:2048',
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
}
