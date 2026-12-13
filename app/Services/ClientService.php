<?php

namespace App\Services;

use App\Models\Client;

class ClientService
{
    /**
     * Create a client directory record.
     */
    public function createClient(array $data): Client
    {
        return Client::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'gst_number' => $data['gst_number'] ?? null,
            'company_name' => $data['company_name'] ?? null,
        ]);
    }
}
