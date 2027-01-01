<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\InvoiceService;
use App\Services\PeriodLockService;
use App\Services\ZohoBooksService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Barryvdh\DomPDF\Facade\Pdf;
use Throwable;

class InvoicePaymentController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected ZohoBooksService $zohoBooksService,
        protected PeriodLockService $periodLockService,
    ) {}

    public function store(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'notes' => 'nullable|string',
        ]);

        try {
            $this->invoiceService->addPayment($invoice, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment added successfully.');
    }

    public function destroy(Request $request, Invoice $invoice, InvoicePayment $payment)
    {
        // Ensure the payment belongs to the invoice
        if ($payment->invoice_id !== $invoice->id) {
            abort(403);
        }

        try {
            $this->periodLockService->assertNotLocked($payment->payment_date, 'delete payment on invoice ' . $invoice->invoice_number);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $deleteInZoho = $request->boolean('delete_in_zoho');
        $hadZoho = !empty($payment->zoho_payment_id);
        $zohoId = (string) ($payment->zoho_payment_id ?? '');

        if ($deleteInZoho && $hadZoho && ctype_digit($zohoId)) {
            try {
                $this->zohoBooksService->deleteCustomerPayment($zohoId);
            } catch (Throwable $e) {
                return back()->withErrors(['zoho' => 'Could not delete payment in Zoho Books: ' . $e->getMessage()]);
            }
        }

        DB::transaction(function () use ($invoice, $payment) {
            $amount = $payment->amount;
            $payment->delete();

            // Add back to balance_due
            $invoice->update([
                'balance_due' => $invoice->balance_due + $amount
            ]);
        });

        $msg = 'Payment deleted successfully.';
        if ($hadZoho && !$deleteInZoho) {
            $msg .= " Note: Zoho payment {$zohoId} still exists in Zoho Books.";
        }

        return back()->with('success', $msg);
    }

    public function downloadReceipt(Invoice $invoice, InvoicePayment $payment)
    {
        if ($payment->invoice_id !== $invoice->id) {
            abort(403);
        }

        $invoice->load(['client']);
        $payment->load(['account']);

        $pdf = Pdf::loadView('invoices.payment_receipt', compact('invoice', 'payment'));
        
        return $pdf->download('Receipt_'.$invoice->invoice_number.'_Payment_'.$payment->id.'.pdf');
    }
}
