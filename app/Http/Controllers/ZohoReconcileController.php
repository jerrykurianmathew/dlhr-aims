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

        $pendingCounts = [
            'advances_failed' => Advance::whereNotNull('zoho_sync_error')->count(),
            'advances_pending' => Advance::whereNull('zoho_payment_id')
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                ->count(),
            'invoices_failed' => Invoice::whereNotNull('zoho_sync_error')->count(),
            'invoices_pending' => Invoice::whereNull('zoho_invoice_id')->count(),
            'expenses_failed' => Expense::whereNotNull('zoho_sync_error')->count(),
            'expenses_pending' => Expense::whereNull('zoho_expense_id')->count(),
        ];

        $failedAdvances = Advance::whereNotNull('zoho_sync_error')->orderBy('date', 'desc')->take(25)->get();
        $failedInvoices = Invoice::whereNotNull('zoho_sync_error')->orderBy('invoice_date', 'desc')->take(25)->get();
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

        $result = $this->zohoBooksService->syncPendingBatch(25);
        $summary = sprintf(
            'Bulk sync finished: %d advance(s), %d invoice(s), %d expense(s) synced.',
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
}
