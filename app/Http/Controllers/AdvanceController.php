<?php

namespace App\Http\Controllers;

use App\Models\Advance;
use App\Models\Room;
use App\Models\Account;
use Illuminate\Http\Request;

class AdvanceController extends Controller
{
    public function index()
    {
        $advances = Advance::with(['rooms', 'paymentMethod'])->latest()->paginate(20);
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

        $advance = Advance::create(collect($validated)->except('room_ids')->toArray());
        $advance->rooms()->sync($request->room_ids);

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
