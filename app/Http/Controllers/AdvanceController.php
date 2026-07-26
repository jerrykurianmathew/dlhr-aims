<?php

namespace App\Http\Controllers;

use App\Models\Advance;
use App\Models\Room;
use Illuminate\Http\Request;

class AdvanceController extends Controller
{
    public function index()
    {
        $advances = Advance::with('room')->latest()->paginate(20);
        return view('advances.index', compact('advances'));
    }

    public function create()
    {
        $rooms = Room::orderBy('room_number')->get();
        return view('advances.create', compact('rooms'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'room_id' => 'required|exists:rooms,id',
            'customer_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
        ]);

        Advance::create($validated);

        return redirect()->route('advances.index')->with('success', 'Advance recorded successfully.');
    }

    public function edit(Advance $advance)
    {
        $rooms = Room::orderBy('room_number')->get();
        return view('advances.edit', compact('advance', 'rooms'));
    }

    public function update(Request $request, Advance $advance)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'booking_date' => 'nullable|date',
            'room_id' => 'required|exists:rooms,id',
            'customer_name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
        ]);

        $advance->update($validated);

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
