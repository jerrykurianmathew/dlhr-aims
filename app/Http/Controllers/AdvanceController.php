<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\GstRate;
use App\Models\Room;
use App\Services\AdvanceService;
use App\Services\ZohoBooksService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Throwable;

class AdvanceController extends Controller
{
    public function __construct(
        protected AdvanceService $advanceService,
        protected ZohoBooksService $zohoBooksService,
    ) {}

    public function index(Request $request)
    {
        $sort = $request->query('sort', 'date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Advance::with(['rooms', 'paymentMethod', 'client', 'gstRate', 'invoice']);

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

        return view('advances.index', compact('advances', 'zohoConfigured'));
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
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'client_id' => 'nullable|exists:clients,id',
            'customer_name' => 'nullable|string|max:255|required_without:client_id',
            'amount' => 'required|numeric|min:0.01',
            'gst_rate_id' => 'nullable|exists:gst_rates,id',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        $this->advanceService->createAdvance($validated);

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
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'client_id' => 'nullable|exists:clients,id',
            'customer_name' => 'nullable|string|max:255|required_without:client_id',
            'amount' => 'required|numeric|min:0.01',
            'gst_rate_id' => 'nullable|exists:gst_rates,id',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        $this->advanceService->updateAdvance($advance, $validated);

        return redirect()->route('advances.index')->with('success', 'Advance updated successfully.');
    }

    public function destroy(Advance $advance)
    {
        $advance->delete();

        return redirect()->route('advances.index')->with('success', 'Advance deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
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
        $advance->load(['rooms', 'paymentMethod', 'client', 'gstRate', 'invoice']);

        $pdf = Pdf::loadView('advances.receipt_voucher', compact('advance'));
        $voucherRef = $advance->receipt_number ?: 'ADV-' . $advance->id;

        return $pdf->download('Receipt_Voucher_' . $voucherRef . '.pdf');
    }
}
