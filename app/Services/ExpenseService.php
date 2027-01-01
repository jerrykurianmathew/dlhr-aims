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
    protected PeriodLockService $periodLockService;

    public function __construct(
        protected ZohoBooksService $zohoBooksService,
        ?PeriodLockService $periodLockService = null,
    ) {
        $this->periodLockService = $periodLockService ?? new PeriodLockService();
    }

    /**
     * Validate and normalize optional Input GST / ITC fields on an expense.
     *
     * @return array{vendor_name: ?string, vendor_gstin: ?string, gst_amount: float, invoice_reference: ?string}
     */
    private function normalizeItcFields(array $data, float $amount, bool $isDrawing, ?Expense $existing = null): array
    {
        $vendorName = array_key_exists('vendor_name', $data)
            ? (trim((string) ($data['vendor_name'] ?? '')) !== '' ? trim((string) $data['vendor_name']) : null)
            : $existing?->vendor_name;

        $vendorGstinRaw = array_key_exists('vendor_gstin', $data)
            ? strtoupper(trim((string) ($data['vendor_gstin'] ?? '')))
            : strtoupper(trim((string) ($existing?->vendor_gstin ?? '')));
        $vendorGstin = $vendorGstinRaw !== '' ? $vendorGstinRaw : null;

        $invoiceRef = array_key_exists('invoice_reference', $data)
            ? (trim((string) ($data['invoice_reference'] ?? '')) !== '' ? trim((string) $data['invoice_reference']) : null)
            : $existing?->invoice_reference;

        $gstAmount = array_key_exists('gst_amount', $data)
            ? round((float) ($data['gst_amount'] ?? 0), 2)
            : round((float) ($existing?->gst_amount ?? 0), 2);

        if ($gstAmount < 0) {
            throw new InvalidArgumentException('Input GST amount cannot be negative.');
        }

        if ($gstAmount > $amount) {
            throw new InvalidArgumentException('Input GST amount cannot exceed the total expense bill amount.');
        }

        if ($isDrawing && $gstAmount > 0) {
            throw new InvalidArgumentException('Input GST (ITC) cannot be claimed on personal / Owner Drawings entries.');
        }

        return [
            'vendor_name' => $isDrawing ? null : $vendorName,
            'vendor_gstin' => $isDrawing ? null : $vendorGstin,
            'gst_amount' => $isDrawing ? 0.0 : $gstAmount,
            'invoice_reference' => $isDrawing ? null : $invoiceRef,
        ];
    }

    /**
     * Create an operational expense or owner drawing while enforcing role, period-lock, ITC, and UTR rules.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function createExpense(array $data, User $actor, bool $autoSyncZoho = true): Expense
    {
        $this->periodLockService->assertNotLocked($data['date'] ?? null, 'record expense');

        $category = ExpenseCategory::findOrFail($data['expense_category_id']);
        $isDrawing = !$category->is_operational;

        if ($isDrawing && !$actor->isAdmin()) {
            throw new AuthorizationException('Unauthorized to record non-operational expenses.');
        }

        if ($isDrawing && trim((string) ($data['utr_number'] ?? '')) === '') {
            throw new InvalidArgumentException('Bank UTR / Reference Number is mandatory for Owner Drawings / Personal Withdrawals.');
        }

        $amount = round((float) $data['amount'], 2);
        $itc = $this->normalizeItcFields($data, $amount, $isDrawing);

        $expense = Expense::create([
            'date' => $data['date'],
            'expense_category_id' => $category->id,
            'vendor_name' => $itc['vendor_name'],
            'vendor_gstin' => $itc['vendor_gstin'],
            'amount' => $amount,
            'gst_amount' => $itc['gst_amount'],
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'utr_number' => $data['utr_number'] ?? null,
            'invoice_reference' => $itc['invoice_reference'],
            'notes' => $data['notes'] ?? null,
            'receipt_image' => $data['receipt_image'] ?? null,
        ]);

        if ($autoSyncZoho) {
            $this->zohoBooksService->tryAutoSyncExpense($expense);
        }

        return $expense->fresh(['category', 'paymentMethod']);
    }

    /**
     * Update an existing expense (partial updates supported), enforcing role, period-lock, ITC, and UTR rules.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function updateExpense(Expense $expense, array $data, User $actor, bool $autoSyncZoho = true): Expense
    {
        $expense->loadMissing('category');
        $wasDrawing = $expense->category && !$expense->category->is_operational;

        $categoryId = array_key_exists('expense_category_id', $data) && !empty($data['expense_category_id'])
            ? (int) $data['expense_category_id']
            : (int) $expense->expense_category_id;
        $category = ExpenseCategory::findOrFail($categoryId);
        $isDrawing = !$category->is_operational;

        if (($wasDrawing || $isDrawing) && !$actor->isAdmin()) {
            throw new AuthorizationException('Unauthorized to modify non-operational expenses.');
        }

        $this->periodLockService->assertNotLocked($expense->date, "edit expense #{$expense->id}");

        $date = array_key_exists('date', $data) && !empty($data['date'])
            ? (string) $data['date']
            : (string) $expense->date;
        $this->periodLockService->assertNotLocked($date, "move expense #{$expense->id}");

        $amount = array_key_exists('amount', $data) && $data['amount'] !== null && $data['amount'] !== ''
            ? round((float) $data['amount'], 2)
            : round((float) $expense->amount, 2);

        if ($amount < 0.01) {
            throw new InvalidArgumentException('Expense amount must be at least 0.01.');
        }

        $utrNumber = array_key_exists('utr_number', $data)
            ? (trim((string) ($data['utr_number'] ?? '')) !== '' ? trim((string) $data['utr_number']) : null)
            : $expense->utr_number;

        if ($isDrawing && trim((string) ($utrNumber ?? '')) === '') {
            throw new InvalidArgumentException('Bank UTR / Reference Number is mandatory for Owner Drawings / Personal Withdrawals.');
        }

        $paymentMethodId = array_key_exists('payment_method_id', $data)
            ? (!empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null)
            : $expense->payment_method_id;

        $notes = array_key_exists('notes', $data)
            ? $data['notes']
            : $expense->notes;

        $receiptImage = array_key_exists('receipt_image', $data)
            ? $data['receipt_image']
            : $expense->receipt_image;

        $itc = $this->normalizeItcFields($data, $amount, $isDrawing, $expense);

        $expense->update([
            'date' => $date,
            'expense_category_id' => $category->id,
            'vendor_name' => $itc['vendor_name'],
            'vendor_gstin' => $itc['vendor_gstin'],
            'amount' => $amount,
            'gst_amount' => $itc['gst_amount'],
            'payment_method_id' => $paymentMethodId,
            'utr_number' => $utrNumber,
            'invoice_reference' => $itc['invoice_reference'],
            'notes' => $notes,
            'receipt_image' => $receiptImage,
        ]);

        $fresh = $expense->fresh(['category', 'paymentMethod']);

        if ($autoSyncZoho) {
            if (!empty($fresh->zoho_expense_id)) {
                $this->zohoBooksService->tryAutoSyncExpenseUpdate($fresh);
            } else {
                $this->zohoBooksService->tryAutoSyncExpense($fresh);
            }
            $fresh = $fresh->fresh(['category', 'paymentMethod']);
        }

        return $fresh;
    }

    /**
     * Atomically update multiple expenses in a single transaction, then trigger Zoho auto-sync per expense.
     *
     * @param  array<int, array{expense: Expense, data: array<string, mixed>}>  $updates
     * @return array<int, Expense>
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function updateExpensesBatch(array $updates, User $actor, bool $autoSyncZoho = true): array
    {
        $updated = DB::transaction(function () use ($updates, $actor): array {
            $results = [];
            foreach ($updates as $entry) {
                $results[] = $this->updateExpense($entry['expense'], $entry['data'], $actor, false);
            }

            return $results;
        });

        if (!$autoSyncZoho) {
            return $updated;
        }

        $synced = [];
        foreach ($updated as $expense) {
            if (!empty($expense->zoho_expense_id)) {
                $this->zohoBooksService->tryAutoSyncExpenseUpdate($expense);
            } else {
                $this->zohoBooksService->tryAutoSyncExpense($expense);
            }
            $synced[] = $expense->fresh(['category', 'paymentMethod']);
        }

        return $synced;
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
