<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

class InvoicePaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated, $invoice) {
            $payment = $invoice->payments()->create($validated);
            
            // Deduct from balance_due
            $invoice->update([
                'balance_due' => max(0, $invoice->balance_due - $payment->amount)
            ]);
        });

        return back()->with('success', 'Payment added successfully.');
    }

    public function destroy(Invoice $invoice, InvoicePayment $payment)
    {
        // Ensure the payment belongs to the invoice
        if ($payment->invoice_id !== $invoice->id) {
            abort(403);
        }

        DB::transaction(function () use ($invoice, $payment) {
            $amount = $payment->amount;
            $payment->delete();
            
            // Add back to balance_due
            $invoice->update([
                'balance_due' => $invoice->balance_due + $amount
            ]);
        });

        return back()->with('success', 'Payment deleted successfully.');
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
