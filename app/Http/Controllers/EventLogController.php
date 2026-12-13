<?php

namespace App\Http\Controllers;

use App\Models\EventLog;
use Illuminate\Http\Request;

class EventLogController extends Controller
{
    public function index(Request $request)
    {
        $query = EventLog::with('user')->latest('id');

        if ($request->filled('source')) {
            $query->where('source', $request->query('source'));
        }

        if ($request->filled('level')) {
            $query->where('level', $request->query('level'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('event', 'like', "%{$search}%")
                        ->orWhere('entity_label', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%");
                });
            }
        }

        $logs = $query->paginate(30)->withQueryString();

        return view('event-logs.index', compact('logs'));
    }

    public function clear()
    {
        EventLog::query()->delete();

        return redirect()->route('event-logs.index')->with('success', 'Event log cleared.');
    }
}
