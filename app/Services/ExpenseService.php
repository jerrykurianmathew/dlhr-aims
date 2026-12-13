<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ExpenseService
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
    ) {}

    /**
     * Create an operational expense or owner drawing while enforcing role and UTR rules.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createExpense(array $data, User $actor, bool $autoSyncZoho = true): Expense
    {
        $category = ExpenseCategory::findOrFail($data['expense_category_id']);
        $isDrawing = !$category->is_operational;

        if ($isDrawing && !$actor->isAdmin()) {
            throw new AuthorizationException('Unauthorized to record non-operational expenses.');
        }

        if ($isDrawing && trim((string) ($data['utr_number'] ?? '')) === '') {
            throw new InvalidArgumentException('Bank UTR / Reference Number is mandatory for Owner Drawings / Personal Withdrawals.');
        }

        $expense = Expense::create([
            'date' => $data['date'],
            'expense_category_id' => $category->id,
            'amount' => (float) $data['amount'],
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'utr_number' => $data['utr_number'] ?? null,
            'notes' => $data['notes'] ?? null,
            'receipt_image' => $data['receipt_image'] ?? null,
        ]);

        if ($autoSyncZoho) {
            $this->zohoBooksService->tryAutoSyncExpense($expense);
        }

        return $expense->fresh(['category', 'paymentMethod']);
    }

    /**
     * Atomically record multiple operational expenses or owner drawings in a single transaction.
     *
     * @param  array<int, array<string, mixed>>  $expensesData
     * @return array<int, Expense>
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createExpensesBatch(array $expensesData, User $actor): array
    {
        $expenses = DB::transaction(function () use ($expensesData, $actor): array {
            $created = [];
            foreach ($expensesData as $itemData) {
                $created[] = $this->createExpense($itemData, $actor, false);
            }

            return $created;
        });

        $synced = [];
        foreach ($expenses as $expense) {
            $this->zohoBooksService->tryAutoSyncExpense($expense);
            $synced[] = $expense->fresh(['category', 'paymentMethod']);
        }

        return $synced;
    }
}
