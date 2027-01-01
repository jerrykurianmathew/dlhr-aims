<?php

namespace App\Http\Controllers;

use App\Models\Advance;
use App\Models\EventLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Services\ZohoBooksService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

class ZohoReconcileController extends Controller
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
    ) {}

    public function index(Request $request)
    {
        $month = (string) $request->query('month', Carbon::now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::now()->format('Y-m');
        }

        $startDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
        $zohoConfigured = $this->zohoBooksService->isConfigured();
        $syncStartDate = $this->zohoBooksService->getSyncStartDate();

        $pendingCounts = [
            'advances_failed' => Advance::whereDate('date', '>=', $syncStartDate)->whereNotNull('zoho_sync_error')->count(),
            'advances_pending' => Advance::whereDate('date', '>=', $syncStartDate)
                ->whereNull('zoho_payment_id')
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                ->count(),
            'invoices_failed' => Invoice::active()->whereDate('invoice_date', '>=', $syncStartDate)->whereNotNull('zoho_sync_error')->count(),
            'invoices_pending' => Invoice::active()->whereDate('invoice_date', '>=', $syncStartDate)
                ->where(function ($q) {
                    $q->whereNull('zoho_invoice_id')
                        ->orWhereNotNull('zoho_sync_error')
                        ->orWhereHas('advances', fn ($aq) => $aq->whereNull('zoho_applied_at')->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', '!=', 'cancelled')))
                        ->orWhere(fn ($pq) => $pq->where('payment_amount', '>', 0)->whereNull('zoho_payment_id'))
                        ->orWhere(fn ($sq) => $sq->where('split_payment_amount', '>', 0)->whereNull('zoho_split_payment_id'))
                        ->orWhereHas('payments', fn ($spq) => $spq->where('amount', '>', 0)->whereNull('zoho_payment_id'));
                })
                ->count(),
            'expenses_failed' => Expense::whereDate('date', '>=', $syncStartDate)->whereNotNull('zoho_sync_error')->count(),
            'expenses_pending' => Expense::whereDate('date', '>=', $syncStartDate)->whereNull('zoho_expense_id')->count(),
        ];

        $failedAdvances = Advance::whereNotNull('zoho_sync_error')->orderBy('date', 'desc')->take(25)->get();
        $failedInvoices = Invoice::active()->whereNotNull('zoho_sync_error')->orderBy('invoice_date', 'desc')->take(25)->get();
        $failedExpenses = Expense::with('category')->whereNotNull('zoho_sync_error')->orderBy('date', 'desc')->take(25)->get();

        $reconciliation = null;
        $reconcileError = null;
        if ($zohoConfigured && $request->boolean('compare')) {
            try {
                $reconciliation = $this->zohoBooksService->reconcileMonth($startDate, $endDate);
            } catch (Throwable $e) {
                $reconcileError = $e->getMessage();
            }
        }

        return view('zoho.reconcile', compact(
            'month',
            'startDate',
            'endDate',
            'syncStartDate',
            'zohoConfigured',
            'pendingCounts',
            'failedAdvances',
            'failedInvoices',
            'failedExpenses',
            'reconciliation',
            'reconcileError'
        ));
    }

    public function syncPending(Request $request)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.']);
        }

        $month = (string) $request->input('month', '');
        $startDate = null;
        $endDate = null;
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $startDate = max($this->zohoBooksService->getSyncStartDate(), Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString());
            $endDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();
        }

        $result = $this->zohoBooksService->syncPendingBatch(25, $startDate, $endDate);
        $summary = sprintf(
            'Bulk sync finished (%s): %d advance(s), %d invoice(s), %d expense(s) synced.',
            $startDate && $endDate ? "{$startDate} to {$endDate}" : ('from ' . $this->zohoBooksService->getSyncStartDate()),
            $result['advances_synced'],
            $result['invoices_synced'],
            $result['expenses_synced']
        );

        if ($result['errors'] !== []) {
            return back()->with('success', $summary)->withErrors([
                'zoho' => count($result['errors']) . ' item(s) failed: ' . implode(' | ', array_slice($result['errors'], 0, 5)),
            ]);
        }

        return back()->with('success', $summary);
    }

    public function clearInvoiceError(Invoice $invoice)
    {
        $invoice->update([
            'zoho_invoice_id' => null,
            'zoho_synced_at' => null,
            'zoho_sync_error' => null,
        ]);

        return back()->with('success', "Cleared Zoho link/error for {$invoice->invoice_number}.");
    }

    public function clearPreCutoffErrors()
    {
        $cutoff = $this->zohoBooksService->getSyncStartDate();
        $cleared = Invoice::whereDate('invoice_date', '<', $cutoff)
            ->whereNotNull('zoho_sync_error')
            ->update([
                'zoho_invoice_id' => null,
                'zoho_synced_at' => null,
                'zoho_sync_error' => null,
            ]);

        return back()->with('success', "Cleared Zoho link/error on {$cleared} pre-{$cutoff} invoice(s).");
    }

    public function linkInvoice(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'zoho_invoice_id' => ['required', 'string', 'max:100'],
        ]);

        $invoice->update([
            'zoho_invoice_id' => trim($validated['zoho_invoice_id']),
            'zoho_synced_at' => now(),
            'zoho_sync_error' => null,
        ]);

        EventLog::record(
            'zoho',
            'info',
            'zoho.invoice.linked_manually',
            "Linked {$invoice->invoice_number} to existing Zoho invoice ID {$validated['zoho_invoice_id']}.",
            'invoice',
            $invoice->id,
            $invoice->invoice_number,
            ['zoho_invoice_id' => trim($validated['zoho_invoice_id'])]
        );

        return back()->with('success', "Linked {$invoice->invoice_number} to Zoho invoice {$validated['zoho_invoice_id']}.");
    }

    public function linkAllMatched(Request $request)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet.']);
        }

        $month = (string) $request->input('month', Carbon::now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::now()->format('Y-m');
        }

        $startDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();

        try {
            $rec = $this->zohoBooksService->reconcileMonth($startDate, $endDate);
            $linked = 0;

            foreach ($rec['unlinked_aims_invoices'] as $invoice) {
                $match = $rec['match_suggestions'][$invoice->id] ?? null;
                if ($match && !empty($match['invoice_id'])) {
                    $invoice->update([
                        'zoho_invoice_id' => (string) $match['invoice_id'],
                        'zoho_synced_at' => now(),
                        'zoho_sync_error' => null,
                    ]);
                    $linked++;
                }
            }

            if ($linked > 0) {
                EventLog::record(
                    'zoho',
                    'info',
                    'zoho.invoices.bulk_linked',
                    "Bulk-linked {$linked} historical invoice(s) for {$month} to existing Zoho invoices.",
                    'zoho_reconcile',
                    null,
                    $month,
                    ['linked_count' => $linked]
                );
            }

            return back()->with('success', "Linked {$linked} exact-matched invoice(s) for {$month}.");
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Bulk link failed: ' . $e->getMessage()]);
        }
    }

    public function markAppliedFromZoho(Request $request)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet.']);
        }

        $month = (string) $request->input('month', Carbon::now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::now()->format('Y-m');
        }

        $startDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromFormat('Y-m', $month)->endOfMonth()->toDateString();

        try {
            $zohoPayments = $this->zohoBooksService->fetchCustomerPaymentsForPeriod($startDate, $endDate);
            $usedPaymentIds = collect($zohoPayments)
                ->filter(fn (array $p): bool => !empty($p['is_advance_payment']) && (float) ($p['unused_amount'] ?? 0) <= 0.01)
                ->pluck('payment_id')
                ->map(fn ($v) => (string) $v)
                ->all();

            $updated = 0;
            if ($usedPaymentIds !== []) {
                $updated = Advance::whereIn('zoho_payment_id', $usedPaymentIds)
                    ->whereNull('zoho_applied_at')
                    ->update(['zoho_applied_at' => now()]);
            }

            return back()->with('success', "Marked {$updated} advance(s) as applied based on Zoho unused_amount = 0.");
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Sync state check failed: ' . $e->getMessage()]);
        }
    }
}
