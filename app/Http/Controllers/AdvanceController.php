<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\GstRate;
use App\Models\Room;
use App\Services\AdvanceService;
use App\Services\BookingOverlapService;
use App\Services\PeriodLockService;
use App\Services\ZohoBooksService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

class AdvanceController extends Controller
{
    public function __construct(
        protected AdvanceService $advanceService,
        protected BookingOverlapService $bookingOverlapService,
        protected ZohoBooksService $zohoBooksService,
        protected PeriodLockService $periodLockService,
    ) {}

    public function index(Request $request)
    {
        $sort = $request->query('sort', 'date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $sourceFilter = trim((string) $request->query('source', ''));

        $query = Advance::with(['rooms', 'room', 'paymentMethod', 'client', 'gstRate', 'invoice']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where('customer_name', 'like', $like)
                    ->orWhere('receipt_number', 'like', $like)
                    ->orWhere('guest_phone', 'like', $like)
                    ->orWhereHas('rooms', fn ($rq) => $rq->where('room_number', 'like', $like));
            });
        }

        match ($statusFilter) {
            'active' => $query->where('is_consumed', false)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled')),
            'consumed' => $query->where(fn ($q) => $q->where('is_consumed', true)->orWhere('status', 'consumed')),
            'cancelled' => $query->where('status', 'cancelled'),
            'zoho_failed' => $query->whereNotNull('zoho_sync_error'),
            'zoho_pending' => $query->whereNull('zoho_payment_id')->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled')),
            default => null,
        };

        if ($sourceFilter === '__unspecified') {
            $query->where(fn ($q) => $q->whereNull('source')->orWhere('source', ''));
        } elseif ($sourceFilter !== '') {
            $query->where('source', $sourceFilter);
        }

        switch ($sort) {
            case 'booking_date':
                $query->orderBy('booking_date', $direction)->orderBy('advances.id', $direction);
                break;
            case 'customer_name':
                $query->orderBy('customer_name', $direction);
                break;
            case 'amount':
                $query->orderBy('amount', $direction);
                break;
            case 'date':
            default:
                $query->orderBy('date', $direction)->orderBy('advances.id', $direction);
                break;
        }

        $advances = $query->paginate(20)->withQueryString();
        $zohoConfigured = $this->zohoBooksService->isConfigured();

        return view('advances.index', compact('advances', 'zohoConfigured', 'search', 'statusFilter', 'sourceFilter'));
    }

    public function create()
    {
        $rooms = Room::orderBy('room_number')->get();
        $accounts = Account::all();
        $clients = Client::orderBy('name')->get();
        $gstRates = GstRate::orderBy('rate_percentage')->get();

        return view('advances.create', compact('rooms', 'accounts', 'clients', 'gstRates'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:booking_date',
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'client_id' => 'nullable|exists:clients,id',
            'customer_name' => 'nullable|string|max:255|required_without:client_id',
            'guest_phone' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:1000',
            'source' => 'nullable|string|max:40',
            'amount' => 'required|numeric|min:0.01',
            'gst_rate_id' => 'nullable|exists:gst_rates,id',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        if (!$request->boolean('allow_overlap') && !empty($validated['booking_date'])) {
            $overlaps = $this->bookingOverlapService->findOverlaps(
                $validated['room_ids'],
                $validated['booking_date'],
                $validated['check_out_date'] ?? null,
            );
            if ($overlaps->isNotEmpty()) {
                $desc = $overlaps->map(fn (Advance $a) => ($a->receipt_number ?: 'ADV-' . $a->id) . " ({$a->customer_name}, Rooms: {$a->roomNumbersLabel()}, {$a->booking_date}" . ($a->check_out_date ? " to {$a->check_out_date}" : '') . ')')->implode('; ');
                return back()->withInput()->withErrors([
                    'booking_date' => "Double-booking warning! Overlaps with existing active booking(s): {$desc}. Tick 'Allow intentional overlap' below if this is deliberate.",
                ]);
            }
        }

        try {
            $this->advanceService->createAdvance($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['date' => $e->getMessage()]);
        }

        return redirect()->route('advances.index')->with('success', 'Advance recorded successfully.');
    }

    public function edit(Advance $advance)
    {
        $advance->load(['rooms', 'client', 'gstRate']);
        $rooms = Room::orderBy('room_number')->get();
        $accounts = Account::all();
        $clients = Client::orderBy('name')->get();
        $gstRates = GstRate::orderBy('rate_percentage')->get();

        return view('advances.edit', compact('advance', 'rooms', 'accounts', 'clients', 'gstRates'));
    }

    public function update(Request $request, Advance $advance)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'check_out_date' => 'nullable|date|after_or_equal:booking_date',
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'client_id' => 'nullable|exists:clients,id',
            'customer_name' => 'nullable|string|max:255|required_without:client_id',
            'guest_phone' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:1000',
            'source' => 'nullable|string|max:40',
            'amount' => 'required|numeric|min:0.01',
            'gst_rate_id' => 'nullable|exists:gst_rates,id',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        if (!$request->boolean('allow_overlap') && !empty($validated['booking_date'])) {
            $overlaps = $this->bookingOverlapService->findOverlaps(
                $validated['room_ids'],
                $validated['booking_date'],
                $validated['check_out_date'] ?? null,
                $advance->id,
            );
            if ($overlaps->isNotEmpty()) {
                $desc = $overlaps->map(fn (Advance $a) => ($a->receipt_number ?: 'ADV-' . $a->id) . " ({$a->customer_name}, Rooms: {$a->roomNumbersLabel()}, {$a->booking_date}" . ($a->check_out_date ? " to {$a->check_out_date}" : '') . ')')->implode('; ');
                return back()->withInput()->withErrors([
                    'booking_date' => "Double-booking warning! Overlaps with existing active booking(s): {$desc}. Tick 'Allow intentional overlap' below if this is deliberate.",
                ]);
            }
        }

        try {
            $this->advanceService->updateAdvance($advance, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('advances.index')->with('success', 'Advance updated successfully.');
    }

    public function cancel(Request $request, Advance $advance)
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'delete_in_zoho' => 'nullable|boolean',
        ]);

        try {
            $deleteInZoho = (bool) ($validated['delete_in_zoho'] ?? false);
            $hadZoho = !empty($advance->zoho_payment_id);
            $this->advanceService->cancelAdvance($advance, $validated['reason'] ?? null, $deleteInZoho);

            $message = 'Advance marked as cancelled.';
            if ($deleteInZoho && $hadZoho) {
                $message .= ' The corresponding Zoho Customer Advance was also deleted.';
            } elseif ($hadZoho) {
                $message .= ' Remember to refund or remove the synced advance payment in Zoho Books if needed.';
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|Throwable $e) {
            return back()->withErrors(['advance' => $e->getMessage()]);
        }
    }

    public function destroy(Request $request, Advance $advance)
    {
        try {
            $this->periodLockService->assertNotLocked($advance->date, 'delete advance ' . ($advance->receipt_number ?: "#{$advance->id}"));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['advance' => $e->getMessage()]);
        }

        $deleteInZoho = $request->boolean('delete_in_zoho');
        $hadZoho = !empty($advance->zoho_payment_id);
        $zohoId = (string) ($advance->zoho_payment_id ?? '');

        if ($deleteInZoho && $hadZoho) {
            try {
                $this->zohoBooksService->deleteCustomerPayment($zohoId);
            } catch (Throwable $e) {
                return back()->withErrors(['zoho' => 'Could not delete advance in Zoho Books: ' . $e->getMessage()]);
            }
        }

        $advance->delete();

        $msg = 'Advance deleted successfully.';
        if ($hadZoho && !$deleteInZoho) {
            $msg .= " Note: Zoho payment {$zohoId} still exists in Zoho Books.";
        }

        return redirect()->route('advances.index')->with('success', $msg);
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        $advances = Advance::whereIn('id', $request->ids)->get();
        try {
            foreach ($advances as $adv) {
                $this->periodLockService->assertNotLocked($adv->date, 'delete advance ' . ($adv->receipt_number ?: "#{$adv->id}"));
            }
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['advance' => $e->getMessage()]);
        }
        Advance::whereIn('id', $request->ids)->delete();

        return redirect()->route('advances.index')->with('success', 'Selected advances deleted successfully.');
    }

    public function syncZoho(Advance $advance)
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return back()->withErrors(['zoho' => 'Zoho Books is not connected yet. Configure it in Settings -> Zoho Books.']);
        }

        try {
            $this->zohoBooksService->syncAdvance($advance);

            return back()->with('success', 'Advance synced as a Customer Advance (Receipt Voucher) in Zoho Books.');
        } catch (Throwable $e) {
            return back()->withErrors(['zoho' => 'Zoho Books sync failed: ' . $e->getMessage()]);
        }
    }

    public function downloadReceipt(Advance $advance)
    {
        return $this->renderReceiptPdf($advance);
    }

    public function downloadReceiptPublic(Advance $advance)
    {
        return $this->renderReceiptPdf($advance);
    }

    private function renderReceiptPdf(Advance $advance)
    {
        $advance->load(['rooms', 'room', 'paymentMethod', 'client', 'gstRate', 'invoice']);

        $pdf = Pdf::loadView('advances.receipt_voucher', compact('advance'));
        $voucherRef = $advance->receipt_number ?: 'ADV-' . $advance->id;

        return $pdf->download('Receipt_Voucher_' . $voucherRef . '.pdf');
    }
}
