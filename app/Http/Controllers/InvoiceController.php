<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Client;
use App\Models\Room;
use App\Models\GstRate;
use App\Models\Account;
use App\Services\InvoiceService;
use App\Services\PeriodLockService;
use App\Services\ZohoBooksService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

class InvoiceController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected ZohoBooksService $zohoBooksService,
        protected PeriodLockService $periodLockService,
    ) {}
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'invoice_date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $sourceFilter = trim((string) $request->query('source', ''));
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
            'paid' => $query->active()->where('balance_due', '<=', 0.009),
            'unpaid' => $query->active()->where('balance_due', '>', 0.009),
            'cancelled' => $query->where('status', 'cancelled'),
            default => null,
        };

        if ($sourceFilter === '__unspecified') {
            $query->where(fn ($q) => $q->whereNull('source')->orWhere('source', ''));
        } elseif ($sourceFilter !== '') {
            $query->where('source', $sourceFilter);
        }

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
        return view('invoices.index', compact('invoices', 'search', 'statusFilter', 'sourceFilter', 'zohoStatus', 'startDate', 'endDate'));
    }

    public function nextNumber(Request $request)
    {
        $validated = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        return response()->json([
            'invoice_number' => $this->invoiceService->generateNextInvoiceNumber($validated['date'] ?? null),
        ]);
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
            'items.*.item_type' => 'nullable|in:room,addon',
            'items.*.room_id' => 'nullable|exists:rooms,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.sac_code' => 'nullable|string|max:20',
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

        try {
            $this->invoiceService->createInvoice($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['payment_amount' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index')->with('success', 'Invoice created successfully.');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances.gstRate', 'advances.paymentMethod']);
        return view('invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        if ($invoice->isCancelled()) {
            return redirect()->route('invoices.show', $invoice)->withErrors(['invoice' => 'Cancelled invoices cannot be edited.']);
        }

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
            'items.*.item_type' => 'nullable|in:room,addon',
            'items.*.room_id' => 'nullable|exists:rooms,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.sac_code' => 'nullable|string|max:20',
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

        $validated['applied_advance_ids'] = $validated['applied_advance_ids'] ?? [];

        try {
            $this->invoiceService->updateInvoice($invoice, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['applied_advance_ids' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index')->with('success', 'Invoice updated successfully.');
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'void_in_zoho' => 'nullable|boolean',
        ]);

        try {
            $voidInZoho = (bool) ($validated['void_in_zoho'] ?? false);
            $hadZoho = !empty($invoice->zoho_invoice_id);
            $this->invoiceService->cancelInvoice($invoice, $validated['reason'] ?? null, $voidInZoho);

            $message = "Invoice {$invoice->invoice_number} marked as cancelled (serial number preserved for GSTR-1 Table 13).";
            if ($voidInZoho && $hadZoho) {
                $message .= ' The corresponding Zoho Books invoice was also voided.';
            } elseif ($hadZoho) {
                $message .= ' Remember to void it in Zoho Books manually if needed.';
            }

            return redirect()->route('invoices.show', $invoice)->with('success', $message);
        } catch (InvalidArgumentException|Throwable $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
    }

    public function destroy(Invoice $invoice)
    {
        try {
            $this->periodLockService->assertNotLocked($invoice->invoice_date, "delete invoice {$invoice->invoice_number}");
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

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
        $invoices = \App\Models\Invoice::whereIn('id', $request->ids)->get();
        try {
            foreach ($invoices as $inv) {
                $this->periodLockService->assertNotLocked($inv->invoice_date, "delete invoice {$inv->invoice_number}");
            }
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
        \App\Models\Invoice::whereIn('id', $request->ids)->delete();
        return redirect()->route('invoices.index')->with('success', 'Selected invoices deleted successfully.');
    }

    public function syncZoho(Invoice $invoice)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.']);
        }

        try {
            $this->zohoBooksService->syncInvoice($invoice, true);

            return back()->with('success', 'Invoice and payments synced to Zoho Books.');
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Zoho Books sync failed: ' . $e->getMessage()]);
        }
    }
}
