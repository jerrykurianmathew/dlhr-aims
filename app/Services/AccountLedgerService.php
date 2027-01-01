<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Advance;
use App\Models\EventLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountLedgerService
{
    protected PeriodLockService $periodLockService;

    public function __construct(?PeriodLockService $periodLockService = null)
    {
        $this->periodLockService = $periodLockService ?? new PeriodLockService();
    }

    /**
     * Compute running balances for all payment_method accounts (or all accounts if none are typed payment_method).
     *
     * @return Collection<int, object>
     */
    public function getAccountBalances(?string $asOfDate = null, bool $includeDrawings = true): Collection
    {
        $accounts = Account::where('type', 'payment_method')->orderBy('name')->get();
        if ($accounts->isEmpty()) {
            $accounts = Account::orderBy('name')->get();
        }

        return $accounts->map(function (Account $account) use ($asOfDate, $includeDrawings) {
            $opening = round((float) ($account->opening_balance ?? 0), 2);
            $openingDate = !empty($account->opening_balance_date) ? (string) $account->opening_balance_date : null;

            $applyRange = function ($query, string $dateExpr, bool $raw = false) use ($openingDate, $asOfDate) {
                if ($openingDate !== null) {
                    $raw
                        ? $query->whereRaw("{$dateExpr} >= ?", [$openingDate])
                        : $query->whereDate($dateExpr, '>=', $openingDate);
                }
                if ($asOfDate !== null && $asOfDate !== '') {
                    $raw
                        ? $query->whereRaw("{$dateExpr} <= ?", [$asOfDate])
                        : $query->whereDate($dateExpr, '<=', $asOfDate);
                }
            };

            $advInQuery = Advance::where('payment_method_id', $account->id)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'));
            $applyRange($advInQuery, 'date');
            $advIn = (float) $advInQuery->sum('amount');

            $invPrimaryQuery = Invoice::active()->where('payment_method_id', $account->id);
            $applyRange($invPrimaryQuery, 'COALESCE(payment_date, invoice_date)', true);
            $invPrimary = (float) $invPrimaryQuery->sum('payment_amount');

            $invSplitQuery = Invoice::active()->where('split_payment_method_id', $account->id);
            $applyRange($invSplitQuery, 'COALESCE(payment_date, invoice_date)', true);
            $invSplit = (float) $invSplitQuery->sum('split_payment_amount');

            $subPayQuery = InvoicePayment::where('payment_method_id', $account->id)
                ->whereHas('invoice', fn ($q) => $q->active());
            $applyRange($subPayQuery, 'payment_date');
            $subPay = (float) $subPayQuery->sum('amount');

            $transfersInQuery = AccountTransfer::where('to_account_id', $account->id);
            $applyRange($transfersInQuery, 'date');
            $transfersIn = (float) $transfersInQuery->sum('amount');

            $expOutQuery = Expense::where('payment_method_id', $account->id)
                ->when(!$includeDrawings, fn ($q) => $q->whereHas('category', fn ($cq) => $cq->where('is_operational', true)));
            $applyRange($expOutQuery, 'date');
            $expOut = (float) $expOutQuery->sum('amount');

            $transfersOutQuery = AccountTransfer::where('from_account_id', $account->id);
            $applyRange($transfersOutQuery, 'date');
            $transfersOut = (float) $transfersOutQuery->sum('amount');

            $totalIn = round($advIn + $invPrimary + $invSplit + $subPay + $transfersIn, 2);
            $totalOut = round($expOut + $transfersOut, 2);

            return (object) [
                'account' => $account,
                'opening_balance' => $opening,
                'opening_balance_date' => $openingDate,
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'transfers_in' => round($transfersIn, 2),
                'transfers_out' => round($transfersOut, 2),
                'current_balance' => round($opening + $totalIn - $totalOut, 2),
            ];
        });
    }

    /**
     * Record a contra transfer between two accounts (e.g. Cash -> Bank deposit).
     *
     * @throws InvalidArgumentException
     */
    public function createTransfer(array $data, ?User $actor = null): AccountTransfer
    {
        $date = (string) ($data['date'] ?? date('Y-m-d'));
        $this->periodLockService->assertNotLocked($date, 'record account transfer');

        $fromId = (int) ($data['from_account_id'] ?? 0);
        $toId = (int) ($data['to_account_id'] ?? 0);
        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($fromId <= 0 || $toId <= 0) {
            throw new InvalidArgumentException('Select both a source account and a destination account.');
        }

        if ($fromId === $toId) {
            throw new InvalidArgumentException('Source and destination accounts must be different.');
        }

        if ($amount < 0.01) {
            throw new InvalidArgumentException('Transfer amount must be at least ₹0.01.');
        }

        return DB::transaction(function () use ($date, $fromId, $toId, $amount, $data, $actor): AccountTransfer {
            $transfer = AccountTransfer::create([
                'date' => $date,
                'from_account_id' => $fromId,
                'to_account_id' => $toId,
                'amount' => $amount,
                'reference_number' => isset($data['reference_number']) && trim((string) $data['reference_number']) !== ''
                    ? trim((string) $data['reference_number'])
                    : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
                'created_by' => $actor?->id,
            ]);

            $transfer->load(['fromAccount', 'toAccount']);

            EventLog::record(
                'system',
                'info',
                'account_transfer.created',
                sprintf(
                    'Recorded contra transfer of ₹%s from %s to %s on %s.',
                    number_format($amount, 2),
                    $transfer->fromAccount?->name ?? "#{$fromId}",
                    $transfer->toAccount?->name ?? "#{$toId}",
                    $date
                ),
                'account_transfer',
                $transfer->id,
                "{$transfer->fromAccount?->name} -> {$transfer->toAccount?->name}",
                [
                    'amount' => $amount,
                    'date' => $date,
                    'from_account_id' => $fromId,
                    'to_account_id' => $toId,
                    'reference_number' => $transfer->reference_number,
                ],
                $actor?->id
            );

            return $transfer;
        });
    }

    /**
     * Delete an existing contra transfer after checking period lock.
     *
     * @throws InvalidArgumentException
     */
    public function deleteTransfer(AccountTransfer $transfer): void
    {
        $this->periodLockService->assertNotLocked($transfer->date, 'delete account transfer');

        $transfer->loadMissing(['fromAccount', 'toAccount']);
        $summary = sprintf(
            'Deleted contra transfer #%d (₹%s, %s -> %s, %s).',
            $transfer->id,
            number_format((float) $transfer->amount, 2),
            $transfer->fromAccount?->name ?? "#{$transfer->from_account_id}",
            $transfer->toAccount?->name ?? "#{$transfer->to_account_id}",
            $transfer->date
        );
        $id = $transfer->id;

        $transfer->delete();

        EventLog::record(
            'system',
            'warning',
            'account_transfer.deleted',
            $summary,
            'account_transfer',
            $id
        );
    }
}
