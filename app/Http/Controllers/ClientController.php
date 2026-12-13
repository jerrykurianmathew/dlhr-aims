<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\ClientService;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function __construct(
        protected ClientService $clientService,
    ) {}
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'name');
        $direction = strtolower($request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Client::query();

        switch ($sort) {
            case 'contact':
            case 'phone':
                $query->orderBy('phone', $direction)->orderBy('email', $direction);
                break;
            case 'email':
                $query->orderBy('email', $direction);
                break;
            case 'company':
            case 'company_name':
                $query->orderBy('company_name', $direction);
                break;
            case 'name':
            default:
                $query->orderBy('name', $direction)->orderBy('id', $direction);
                break;
        }

        $clients = $query->paginate(20)->withQueryString();
        return view('clients.index', compact('clients'));
    }

    public function create()
    {
        return view('clients.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'gst_number' => 'nullable|string|max:50',
            'company_name' => 'nullable|string|max:255',
        ]);

        $this->clientService->createClient($validated);

        return redirect()->route('clients.index')->with('success', 'Client created successfully.');
    }

    public function edit(Client $client)
    {
        return view('clients.edit', compact('client'));
    }

    public function update(Request $request, Client $client)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'gst_number' => 'nullable|string|max:50',
            'company_name' => 'nullable|string|max:255',
        ]);

        $client->update($validated);

        return redirect()->route('clients.index')->with('success', 'Client updated successfully.');
    }

    public function destroy(Client $client)
    {
        $client->delete();
        return redirect()->route('clients.index')->with('success', 'Client deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array']);
        \App\Models\Client::whereIn('id', $request->ids)->delete();
        return redirect()->route('clients.index')->with('success', 'Selected clients deleted successfully.');
    }
}
