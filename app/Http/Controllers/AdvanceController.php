<?php

namespace App\Http\Controllers;

use App\Models\Advance;
use App\Models\Room;
use App\Models\Account;
use App\Services\AdvanceService;
use Illuminate\Http\Request;

class AdvanceController extends Controller
{
    public function __construct(
        protected AdvanceService $advanceService,
    ) {}
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'date');
        $direction = strtolower($request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Advance::with(['rooms', 'paymentMethod']);

        switch ($sort) {
            case 'booking_date':
                $query->orderBy('booking_date', $direction);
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
        return view('advances.index', compact('advances'));
    }

    public function create()
    {
        $rooms = Room::orderBy('room_number')->get();
        $accounts = Account::all();
        return view('advances.create', compact('rooms', 'accounts'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'customer_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        $this->advanceService->createAdvance($validated);

        return redirect()->route('advances.index')->with('success', 'Advance recorded successfully.');
    }

    public function edit(Advance $advance)
    {
        $advance->load('rooms');
        $rooms = Room::orderBy('room_number')->get();
        $accounts = Account::all();
        return view('advances.edit', compact('advance', 'rooms', 'accounts'));
    }

    public function update(Request $request, Advance $advance)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'room_ids' => 'required|array',
            'room_ids.*' => 'exists:rooms,id',
            'customer_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'nullable|exists:accounts,id',
        ]);

        $advance->update(collect($validated)->except('room_ids')->toArray());
        $advance->rooms()->sync($request->room_ids);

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
        \App\Models\Advance::whereIn('id', $request->ids)->delete();
        return redirect()->route('advances.index')->with('success', 'Selected advances deleted successfully.');
    }
}
