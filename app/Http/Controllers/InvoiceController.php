<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Client;
use App\Models\Room;
use App\Models\GstRate;
use App\Models\Account;
use App\Models\EventLog;
use App\Services\InvoiceService;
use App\Services\ZohoBooksService;
use App\Support\IndianMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class InvoiceController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected ZohoBooksService $zohoBooksService,
    ) {}
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'invoice_date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $zohoStatus = trim((string) $request->query('zoho_status', ''));
        $startDate = trim((string) $request->query('start_date', ''));
        $endDate = trim((string) $request->query('end_date', ''));

        $query = Invoice::with(['client', 'advances:id,invoice_id,zoho_applied_at,zoho_payment_id,zoho_sync_error']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where('invoice_number', 'like', $like)
                    ->orWhere('client_name', 'like', $like)
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $like)->orWhere('company_name', 'like', $like));
            });
        }

        match ($statusFilter) {
            'paid' => $query->where('balance_due', '<=', 0.009),
            'unpaid' => $query->where('balance_due', '>', 0.009),
            default => null,
        };

        match ($zohoStatus) {
            'synced' => $query->whereNotNull('zoho_invoice_id')->whereNull('zoho_sync_error'),
            'unlinked' => $query->whereNull('zoho_invoice_id'),
            'failed' => $query->whereNotNull('zoho_sync_error'),
            default => null,
        };

        if ($startDate !== '') {
            $query->whereDate('invoice_date', '>=', $startDate);
        }
        if ($endDate !== '') {
            $query->whereDate('invoice_date', '<=', $endDate);
        }

        switch ($sort) {
            case 'invoice_number':
                $query->orderBy('invoice_number', $direction);
                break;
            case 'client':
                $query->leftJoin('clients', 'invoices.client_id', '=', 'clients.id')
                      ->select('invoices.*')
                      ->orderByRaw("COALESCE(clients.name, invoices.client_name) {$direction}");
                break;
            case 'total_amount':
                $query->orderBy('total_amount', $direction);
                break;
            case 'balance':
                $query->orderBy('balance_due', $direction);
                break;
            case 'invoice_date':
            default:
                $query->orderBy('invoice_date', $direction)->orderBy('invoices.id', $direction);
                break;
        }

        $invoices = $query->paginate(20)->withQueryString();
        return view('invoices.index', compact('invoices', 'search', 'statusFilter', 'zohoStatus', 'startDate', 'endDate'));
    }


    public function create(Request $request)
    {
        $clients = Client::all();
        $rooms = Room::where('status', 'available')->get();
        $gstRates = GstRate::all();
        $accounts = Account::all();

        $unconsumedAdvances = \App\Models\Advance::with('rooms:id')
            ->where('is_consumed', false)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->get()
            ->map(function ($adv) {
                return [
                    'id' => $adv->id,
                    'receipt_number' => $adv->receipt_number,
                    'amount' => $adv->amount,
                    'taxable_amount' => $adv->taxable_amount,
                    'gst_amount' => $adv->gst_amount,
                    'gst_rate_id' => $adv->gst_rate_id,
                    'client_id' => $adv->client_id,
                    'booking_date' => $adv->booking_date,
                    'check_out_date' => $adv->check_out_date,
                    'room_ids' => $adv->rooms->pluck('id')->toArray(),
                    'customer_name' => $adv->customer_name,
                    'date' => $adv->date,
                ];
            });

        $prefillAdvance = null;
        if ($request->filled('advance_id')) {
            $adv = \App\Models\Advance::with(['rooms', 'client'])
                ->where('id', (int) $request->query('advance_id'))
                ->where('is_consumed', false)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                ->first();

            if ($adv) {
                $nights = 1;
                if ($adv->booking_date && $adv->check_out_date) {
                    $diff = \Carbon\Carbon::parse($adv->booking_date)->diffInDays(\Carbon\Carbon::parse($adv->check_out_date), false);
                    $nights = max(1, (int) $diff);
                }

                $prefillAdvance = [
                    'id' => $adv->id,
                    'client_id' => $adv->client_id,
                    'customer_name' => $adv->customer_name,
                    'source' => $adv->source,
                    'check_in_date' => $adv->booking_date ?: date('Y-m-d'),
                    'check_out_date' => $adv->check_out_date ?: '',
                    'gst_rate_id' => $adv->gst_rate_id ?: ($gstRates->first()->id ?? ''),
                    'rooms' => $adv->rooms->map(fn ($r) => [
                        'room_id' => (string) $r->id,
                        'base_rate' => (float) $r->base_rate,
                        'nights' => $nights,
                    ])->values()->all(),
                ];
            }
        }

        // Generate a new invoice number (simple implementation)
        $invoiceNumber = $this->invoiceService->generateNextInvoiceNumber();

        return view('invoices.create', compact('clients', 'rooms', 'gstRates', 'accounts', 'invoiceNumber', 'unconsumedAdvances', 'prefillAdvance'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'invoice_number' => 'required|string|unique:invoices',
            'invoice_date' => 'required|date',
            'check_in_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:check_in_date',
            'client_id' => 'nullable|exists:clients,id|required_without:client_name',
            'client_name' => 'nullable|string|max:255|required_without:client_id',
            'customer_notes' => 'nullable|string',
            'source' => 'nullable|string|max:40',
            'items' => 'required|array|min:1',
            'items.*.room_id' => 'required|exists:rooms,id',
            'items.*.nights' => 'required|integer|min:1',
            'items.*.base_rate' => 'required|numeric|min:0',
            'items.*.gst_rate_id' => 'required|exists:gst_rates,id',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'advance_paid' => 'nullable|numeric|min:0',
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_date' => 'nullable|date',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'split_payment_amount' => 'nullable|numeric|min:0',
            'split_payment_method_id' => 'nullable|exists:accounts,id',
            'adjustment' => 'nullable|numeric',
            'applied_advance_ids' => 'nullable|array',
            'applied_advance_ids.*' => 'exists:advances,id',
        ]);

        $this->invoiceService->createInvoice($validated);

        return redirect()->route('invoices.index')->with('success', 'Invoice created successfully.');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances.gstRate', 'advances.paymentMethod']);
        return view('invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        $invoice->load(['items']);
        $clients = Client::all();
        $rooms = Room::all();
        $gstRates = GstRate::all();
        $accounts = Account::all();
        
        $unconsumedAdvances = \App\Models\Advance::with('rooms:id')
            ->where(function ($query) use ($invoice) {
                $query->where(function ($q) {
                    $q->where('is_consumed', false)
                        ->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', '!=', 'cancelled'));
                })->orWhere('invoice_id', $invoice->id);
            })
            ->get()
            ->map(function ($adv) use ($invoice) {
                return [
                    'id' => $adv->id,
                    'receipt_number' => $adv->receipt_number,
                    'amount' => $adv->amount,
                    'taxable_amount' => $adv->taxable_amount,
                    'gst_amount' => $adv->gst_amount,
                    'client_id' => $adv->client_id,
                    'booking_date' => $adv->booking_date,
                    'room_ids' => $adv->rooms->pluck('id')->toArray(),
                    'customer_name' => $adv->customer_name,
                    'date' => $adv->date,
                    'is_applied' => $adv->invoice_id === $invoice->id,
                ];
            });
        
        return view('invoices.edit', compact('invoice', 'clients', 'rooms', 'gstRates', 'accounts', 'unconsumedAdvances'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'invoice_date' => 'required|date',
            'check_in_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:check_in_date',
            'client_id' => 'nullable|exists:clients,id|required_without:client_name',
            'client_name' => 'nullable|string|max:255|required_without:client_id',
            'customer_notes' => 'nullable|string',
            'source' => 'nullable|string|max:40',
            'items' => 'required|array|min:1',
            'items.*.room_id' => 'required|exists:rooms,id',
            'items.*.nights' => 'required|integer|min:1',
            'items.*.base_rate' => 'required|numeric|min:0',
            'items.*.gst_rate_id' => 'required|exists:gst_rates,id',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'advance_paid' => 'nullable|numeric|min:0',
            'payment_amount' => 'nullable|numeric|min:0',
            'payment_date' => 'nullable|date',
            'payment_method_id' => 'nullable|exists:accounts,id',
            'split_payment_amount' => 'nullable|numeric|min:0',
            'split_payment_method_id' => 'nullable|exists:accounts,id',
            'adjustment' => 'nullable|numeric',
            'applied_advance_ids' => 'nullable|array',
            'applied_advance_ids.*' => 'exists:advances,id',
        ]);

        DB::transaction(function () use ($validated, $invoice, $request) {
            $clientObj = !empty($validated['client_id']) ? Client::find($validated['client_id']) : null;
            $isInterState = IndianMoney::isInterState($clientObj?->gst_number);

            $invoice->update([
                'invoice_date' => $validated['invoice_date'],
                'check_in_date' => $validated['check_in_date'] ?? null,
                'check_out_date' => $validated['check_out_date'] ?? null,
                'client_id' => !empty($validated['client_id']) ? $validated['client_id'] : null,
                'client_name' => !empty($validated['client_id']) ? null : ($validated['client_name'] ?? null),
                'customer_notes' => $validated['customer_notes'],
                'source' => isset($validated['source']) && trim((string) $validated['source']) !== '' ? trim((string) $validated['source']) : null,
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
            $totalIgst = 0;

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

                $taxableAmount = round(max(0.0, $baseAmount - $discountAmount), 2);
                $gstRate = GstRate::find($itemData['gst_rate_id']);
                $gstPercentage = $gstRate ? (float) $gstRate->rate_percentage : 0.0;

                if ($isInterState) {
                    $cgst = 0.0;
                    $sgst = 0.0;
                    $igst = round($taxableAmount * ($gstPercentage / 100), 2);
                    $gstAmount = $igst;
                } else {
                    $halfPercentage = $gstPercentage / 2;
                    $cgst = round($taxableAmount * ($halfPercentage / 100), 2);
                    $sgst = round($taxableAmount * ($halfPercentage / 100), 2);
                    $igst = 0.0;
                    $gstAmount = round($cgst + $sgst, 2);
                }
                $totalItemAmount = round($taxableAmount + $gstAmount, 2);

                $totalTaxable += $taxableAmount;
                $totalGst += $gstAmount;
                $totalIgst += $igst;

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
                    'igst' => $igst,
                    'total' => $totalItemAmount,
                ]);
            }

            $adjustment = (float) ($validated['adjustment'] ?? 0);
            $totalAmount = $totalTaxable + $totalGst + $adjustment;
            
            $paymentAmount = (float)($validated['payment_amount'] ?? 0);
            $splitPaymentAmount = (float)($validated['split_payment_amount'] ?? 0);
            
            $totalPayments = $invoice->payments()->sum('amount');
            $balanceDue = max(0, $totalAmount - (float)($validated['advance_paid'] ?? 0) - $paymentAmount - $splitPaymentAmount - $totalPayments);

            $invoice->update([
                'taxable_amount' => $totalTaxable,
                'gst_amount' => $totalGst,
                'igst_amount' => $totalIgst,
                'total_amount' => $totalAmount,
                'balance_due' => $balanceDue,
                'payment_amount' => $paymentAmount,
                'payment_date' => ($paymentAmount > 0 || $splitPaymentAmount > 0)
                    ? (!empty($validated['payment_date']) ? $validated['payment_date'] : $validated['invoice_date'])
                    : null,
            ]);

            // Track any already-synced Zoho advances removed from this invoice for audit visibility
            $newAdvanceIds = array_map('intval', $validated['applied_advance_ids'] ?? []);
            $previouslyApplied = \App\Models\Advance::where('invoice_id', $invoice->id)->get();
            foreach ($previouslyApplied as $prevAdv) {
                if (!empty($prevAdv->zoho_applied_at) && !in_array((int) $prevAdv->id, $newAdvanceIds, true)) {
                    EventLog::record(
                        'zoho',
                        'warning',
                        'zoho.advance.unlinked_after_apply',
                        sprintf(
                            'Advance %s was unlinked from invoice %s after already being applied in Zoho Books. Verify Zoho manually.',
                            $prevAdv->receipt_number ?: "#{$prevAdv->id}",
                            $invoice->invoice_number
                        ),
                        'invoice',
                        $invoice->id,
                        $invoice->invoice_number,
                        ['advance_id' => $prevAdv->id, 'zoho_payment_id' => $prevAdv->zoho_payment_id]
                    );
                }
            }

            // Reset previously applied advances for this invoice
            \App\Models\Advance::where('invoice_id', $invoice->id)
                ->update([
                    'is_consumed' => false,
                    'status' => 'active',
                    'invoice_id' => null
                ]);

            // Mark newly applied advances as consumed
            if (!empty($newAdvanceIds)) {
                \App\Models\Advance::whereIn('id', $newAdvanceIds)
                    ->update([
                        'is_consumed' => true,
                        'status' => 'consumed',
                        'invoice_id' => $invoice->id
                    ]);
            }
        });

        return redirect()->route('invoices.index')->with('success', 'Invoice updated successfully.');
    }

    public function destroy(Invoice $invoice)
    {
        $zohoId = (string) ($invoice->zoho_invoice_id ?? '');
        $invoice->delete();

        $msg = 'Invoice deleted successfully.';
        if ($zohoId !== '') {
            $msg .= " Note: Zoho invoice {$zohoId} still exists in Zoho Books — void/delete it there manually if needed.";
        }

        return redirect()->route('invoices.index')->with('success', $msg);
    }

    public function download(Invoice $invoice)
    {
        return $this->renderInvoicePdf($invoice);
    }

    public function downloadPublic(Invoice $invoice)
    {
        return $this->renderInvoicePdf($invoice);
    }

    private function renderInvoicePdf(Invoice $invoice)
    {
        $invoice->load(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances.gstRate', 'advances.paymentMethod']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('invoices.pdf', compact('invoice'));

        return $pdf->download('Invoice_' . $invoice->invoice_number . '.pdf');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        \App\Models\Invoice::whereIn('id', $request->ids)->delete();
        return redirect()->route('invoices.index')->with('success', 'Selected invoices deleted successfully.');
    }

    public function syncZoho(Invoice $invoice)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.']);
        }

        try {
            $this->zohoBooksService->syncInvoice($invoice);

            return back()->with('success', 'Invoice and payments synced to Zoho Books.');
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Zoho Books sync failed: ' . $e->getMessage()]);
        }
    }
}
