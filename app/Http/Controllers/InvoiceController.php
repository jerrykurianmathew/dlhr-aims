<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Client;
use App\Models\Room;
use App\Models\GstRate;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index()
    {
        $invoices = Invoice::with('client')->latest('invoice_date')->paginate(20);
        return view('invoices.index', compact('invoices'));
    }

    public function create()
    {
        $clients = Client::all();
        $rooms = Room::where('status', 'available')->get();
        $gstRates = GstRate::all();
        $accounts = Account::all();
        
        $roomAdvances = \App\Models\Advance::selectRaw('room_id, SUM(amount) as total_amount')
            ->where('is_consumed', false)
            ->groupBy('room_id')
            ->pluck('total_amount', 'room_id');
        
        // Generate a new invoice number (simple implementation)
        $latestInvoice = Invoice::latest('id')->first();
        $nextId = $latestInvoice ? $latestInvoice->id + 1 : 1;
        $invoiceNumber = 'INV-' . date('ym') . '-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);

        return view('invoices.create', compact('clients', 'rooms', 'gstRates', 'accounts', 'invoiceNumber', 'roomAdvances'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'invoice_number' => 'required|string|unique:invoices',
            'invoice_date' => 'required|date',
            'check_in_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:check_in_date',
            'client_id' => 'required|exists:clients,id',
            'customer_notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.room_id' => 'required|exists:rooms,id',
            'items.*.nights' => 'required|integer|min:1',
            'items.*.base_rate' => 'required|numeric|min:0',
            'items.*.gst_rate_id' => 'required|exists:gst_rates,id',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'advance_paid' => 'nullable|numeric|min:0',
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'split_payment_amount' => 'nullable|numeric|min:0',
            'split_payment_method_id' => 'nullable|exists:accounts,id',
            'adjustment' => 'nullable|numeric',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $invoice = Invoice::create([
                'invoice_number' => $validated['invoice_number'],
                'invoice_date' => $validated['invoice_date'],
                'check_in_date' => $validated['check_in_date'] ?? null,
                'check_out_date' => $validated['check_out_date'] ?? null,
                'client_id' => $validated['client_id'],
                'customer_notes' => $validated['customer_notes'],
                'advance_paid' => (float) ($validated['advance_paid'] ?? 0),
                'payment_method_id' => $validated['payment_method_id'],
                'split_payment_amount' => !empty($validated['split_payment_amount']) ? (float)$validated['split_payment_amount'] : null,
                'split_payment_method_id' => $validated['split_payment_method_id'] ?? null,
                'adjustment' => (float) ($validated['adjustment'] ?? 0),
            ]);

            $totalTaxable = 0;
            $totalGst = 0;

            foreach ($validated['items'] as $itemData) {
                $baseAmount = $itemData['nights'] * $itemData['base_rate'];
                $discountAmount = 0;
                
                if (!empty($itemData['discount_type']) && !empty($itemData['discount_value'])) {
                    if ($itemData['discount_type'] == 'percentage') {
                        $discountAmount = $baseAmount * ($itemData['discount_value'] / 100);
                    } else {
                        $discountAmount = $itemData['discount_value'];
                    }
                }

                $taxableAmount = $baseAmount - $discountAmount;
                $gstRate = GstRate::find($itemData['gst_rate_id']);
                $gstPercentage = $gstRate ? $gstRate->rate_percentage : 0;
                
                $gstAmount = $taxableAmount * ($gstPercentage / 100);
                $cgst = $gstAmount / 2;
                $sgst = $gstAmount / 2;
                $totalItemAmount = $taxableAmount + $gstAmount;

                $totalTaxable += $taxableAmount;
                $totalGst += $gstAmount;

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'room_id' => $itemData['room_id'],
                    'nights' => $itemData['nights'],
                    'base_rate' => $itemData['base_rate'],
                    'gst_rate_id' => $itemData['gst_rate_id'],
                    'discount_type' => $itemData['discount_type'] ?? null,
                    'discount_value' => $itemData['discount_value'] ?? null,
                    'amount' => $taxableAmount,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'total' => $totalItemAmount,
                ]);

                // Optional: Update room status
                // Room::where('id', $itemData['room_id'])->update(['status' => 'occupied']);
            }

            $adjustment = (float) ($validated['adjustment'] ?? 0);
            $totalAmount = $totalTaxable + $totalGst + $adjustment;
            
            $paymentAmount = (float)($validated['payment_amount'] ?? 0);
            $splitPaymentAmount = (float)($validated['split_payment_amount'] ?? 0);
            $balanceDue = max(0, $totalAmount - (float)($validated['advance_paid'] ?? 0) - $paymentAmount - $splitPaymentAmount);

            $invoice->update([
                'taxable_amount' => $totalTaxable,
                'gst_amount' => $totalGst,
                'total_amount' => $totalAmount,
                'balance_due' => $balanceDue,
                'payment_amount' => $paymentAmount,
            ]);

            // Mark advances for the invoiced rooms as consumed
            $roomIds = collect($validated['items'])->pluck('room_id')->unique()->toArray();
            \App\Models\Advance::whereIn('room_id', $roomIds)
                ->where('is_consumed', false)
                ->update(['is_consumed' => true]);
        });

        return redirect()->route('invoices.index')->with('success', 'Invoice created successfully.');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['client', 'items.room', 'items.gstRate']);
        return view('invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        $invoice->load(['items']);
        $clients = Client::all();
        $rooms = Room::all();
        $gstRates = GstRate::all();
        $accounts = Account::all();
        
        $roomAdvances = \App\Models\Advance::selectRaw('room_id, SUM(amount) as total_amount')
            ->where('is_consumed', false)
            ->groupBy('room_id')
            ->pluck('total_amount', 'room_id');
        
        return view('invoices.edit', compact('invoice', 'clients', 'rooms', 'gstRates', 'accounts', 'roomAdvances'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'invoice_date' => 'required|date',
            'check_in_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:check_in_date',
            'client_id' => 'required|exists:clients,id',
            'customer_notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.room_id' => 'required|exists:rooms,id',
            'items.*.nights' => 'required|integer|min:1',
            'items.*.base_rate' => 'required|numeric|min:0',
            'items.*.gst_rate_id' => 'required|exists:gst_rates,id',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'advance_paid' => 'nullable|numeric|min:0',
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'split_payment_amount' => 'nullable|numeric|min:0',
            'split_payment_method_id' => 'nullable|exists:accounts,id',
            'adjustment' => 'nullable|numeric',
        ]);

        DB::transaction(function () use ($validated, $invoice, $request) {
            $invoice->update([
                'invoice_date' => $validated['invoice_date'],
                'check_in_date' => $validated['check_in_date'] ?? null,
                'check_out_date' => $validated['check_out_date'] ?? null,
                'client_id' => $validated['client_id'],
                'customer_notes' => $validated['customer_notes'],
                'advance_paid' => (float) ($validated['advance_paid'] ?? 0),
                'payment_method_id' => $validated['payment_method_id'],
                'split_payment_amount' => !empty($validated['split_payment_amount']) ? (float)$validated['split_payment_amount'] : null,
                'split_payment_method_id' => $validated['split_payment_method_id'] ?? null,
                'adjustment' => (float) ($validated['adjustment'] ?? 0),
            ]);

            // Clear old items
            $invoice->items()->delete();

            $totalTaxable = 0;
            $totalGst = 0;

            foreach ($validated['items'] as $itemData) {
                $baseAmount = $itemData['nights'] * $itemData['base_rate'];
                $discountAmount = 0;
                
                if (!empty($itemData['discount_type']) && !empty($itemData['discount_value'])) {
                    if ($itemData['discount_type'] == 'percentage') {
                        $discountAmount = $baseAmount * ($itemData['discount_value'] / 100);
                    } else {
                        $discountAmount = $itemData['discount_value'];
                    }
                }

                $taxableAmount = $baseAmount - $discountAmount;
                $gstRate = GstRate::find($itemData['gst_rate_id']);
                $gstPercentage = $gstRate ? $gstRate->rate_percentage : 0;
                
                $gstAmount = $taxableAmount * ($gstPercentage / 100);
                $cgst = $gstAmount / 2;
                $sgst = $gstAmount / 2;
                $totalItemAmount = $taxableAmount + $gstAmount;

                $totalTaxable += $taxableAmount;
                $totalGst += $gstAmount;

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'room_id' => $itemData['room_id'],
                    'nights' => $itemData['nights'],
                    'base_rate' => $itemData['base_rate'],
                    'gst_rate_id' => $itemData['gst_rate_id'],
                    'discount_type' => $itemData['discount_type'] ?? null,
                    'discount_value' => $itemData['discount_value'] ?? null,
                    'amount' => $taxableAmount,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'total' => $totalItemAmount,
                ]);
            }

            $adjustment = (float) ($validated['adjustment'] ?? 0);
            $totalAmount = $totalTaxable + $totalGst + $adjustment;
            
            $paymentAmount = (float)($validated['payment_amount'] ?? 0);
            $splitPaymentAmount = (float)($validated['split_payment_amount'] ?? 0);
            $balanceDue = max(0, $totalAmount - (float)($validated['advance_paid'] ?? 0) - $paymentAmount - $splitPaymentAmount);

            $invoice->update([
                'taxable_amount' => $totalTaxable,
                'gst_amount' => $totalGst,
                'total_amount' => $totalAmount,
                'balance_due' => $balanceDue,
                'payment_amount' => $paymentAmount,
            ]);

            // Mark advances for the invoiced rooms as consumed
            $roomIds = collect($validated['items'])->pluck('room_id')->unique()->toArray();
            \App\Models\Advance::whereIn('room_id', $roomIds)
                ->where('is_consumed', false)
                ->update(['is_consumed' => true]);
        });

        return redirect()->route('invoices.index')->with('success', 'Invoice updated successfully.');
    }

    public function destroy(Invoice $invoice)
    {
        $invoice->delete();
        return redirect()->route('invoices.index')->with('success', 'Invoice deleted successfully.');
    }

    public function download(Invoice $invoice)
    {
        $invoice->load(['client', 'items.room', 'items.gstRate']);
        
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('invoices.pdf', compact('invoice'));
        
        return $pdf->download('Invoice_'.$invoice->invoice_number.'.pdf');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        \App\Models\Invoice::whereIn('id', $request->ids)->delete();
        return redirect()->route('invoices.index')->with('success', 'Selected invoices deleted successfully.');
    }
}
