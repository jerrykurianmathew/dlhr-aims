<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'room_number');
        $direction = strtolower($request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Room::query();

        switch ($sort) {
            case 'room_type':
                $query->orderBy('room_type', $direction);
                break;
            case 'base_rate':
                $query->orderBy('base_rate', $direction);
                break;
            case 'status':
                $query->orderBy('status', $direction);
                break;
            case 'room_number':
            default:
                $query->orderBy('room_number', $direction)->orderBy('id', $direction);
                break;
        }

        $rooms = $query->paginate(20)->withQueryString();
        return view('rooms.index', compact('rooms'));
    }

    public function create()
    {
        return view('rooms.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'room_number' => 'required|string|max:50|unique:rooms',
            'room_type' => 'required|string|max:100',
            'base_rate' => 'required|numeric|min:0',
            'status' => 'required|in:available,occupied,maintenance',
        ]);

        Room::create($validated);

        return redirect()->route('rooms.index')->with('success', 'Room created successfully.');
    }

    public function edit(Room $room)
    {
        return view('rooms.edit', compact('room'));
    }

    public function update(Request $request, Room $room)
    {
        $validated = $request->validate([
            'room_number' => 'required|string|max:50|unique:rooms,room_number,'.$room->id,
            'room_type' => 'required|string|max:100',
            'base_rate' => 'required|numeric|min:0',
            'status' => 'required|in:available,occupied,maintenance',
        ]);

        $room->update($validated);

        return redirect()->route('rooms.index')->with('success', 'Room updated successfully.');
    }

    public function destroy(Room $room)
    {
        $room->delete();
        return redirect()->route('rooms.index')->with('success', 'Room deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        \App\Models\Room::whereIn('id', $request->ids)->delete();
        return redirect()->route('rooms.index')->with('success', 'Selected rooms deleted successfully.');
    }
}
