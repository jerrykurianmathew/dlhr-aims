<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Services\AccountLedgerService;
use App\Services\PeriodLockService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AccountTransferController extends Controller
{
    public function __construct(
        protected AccountLedgerService $ledgerService,
        protected PeriodLockService $periodLockService,
    ) {}

    public function index()
    {
        $user = auth()->user();
        $accounts = Account::where('type', 'payment_method')->orderBy('name')->get();
        if ($accounts->isEmpty()) {
            $accounts = Account::orderBy('name')->get();
        }

        $balances = $user?->canViewTotals()
            ? $this->ledgerService->getAccountBalances(null, $user->canViewDrawings())
            : collect();

        $transfers = AccountTransfer::with(['fromAccount', 'toAccount', 'creator'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(25);

        $periodLockDate = $this->periodLockService->getLockDate();

        return view('account-transfers.index', compact('accounts', 'balances', 'transfers', 'periodLockDate'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'from_account_id' => 'required|exists:accounts,id|different:to_account_id',
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ], [
            'from_account_id.different' => 'Source and destination accounts must be different.',
        ]);

        try {
            $this->ledgerService->createTransfer($validated, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['transfer' => $e->getMessage()]);
        }

        return redirect()->route('account-transfers.index')->with('success', 'Contra transfer recorded successfully.');
    }

    public function destroy(AccountTransfer $accountTransfer)
    {
        try {
            $this->ledgerService->deleteTransfer($accountTransfer);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }

        return redirect()->route('account-transfers.index')->with('success', 'Contra transfer deleted.');
    }
}
