<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SearchClientsTool extends AimsTool
{
    protected string $name = 'search_clients';

    protected string $title = 'Search Clients';

    protected string $description = 'Search existing clients in the directory by name, company name, phone, email, or GST number. Returns matching client IDs and details.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->max(255)->description('Optional search text matching name, company, phone, email, or GSTIN. Omit or pass empty string to list recent clients.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Maximum number of clients to return (1-50, default 20).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $search = trim((string) ($validated['query'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 20);

        $clientsQuery = Client::query()->orderBy('name');

        if ($search !== '') {
            $clientsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('gst_number', 'like', "%{$search}%");
            });
        }

        $clients = $clientsQuery->limit($limit)->get();

        return $this->jsonResponse([
            'count' => $clients->count(),
            'clients' => $clients->map(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'company_name' => $client->company_name,
                'phone' => $client->phone,
                'email' => $client->email,
                'gst_number' => $client->gst_number,
                'address' => $client->address,
            ])->values()->all(),
        ]);
    }
}
