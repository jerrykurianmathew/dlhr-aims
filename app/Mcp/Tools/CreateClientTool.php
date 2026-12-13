<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Services\ClientService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateClientTool extends AimsTool
{
    protected string $name = 'create_client';

    protected string $title = 'Create Client';

    protected string $description = 'Add a new client to the DLHR AIMS client directory.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(255)->description('Client full name.')->required(),
            'company_name' => $schema->string()->max(255)->description('Optional company / organization name.'),
            'phone' => $schema->string()->max(20)->description('Optional phone number.'),
            'email' => $schema->string()->max(255)->description('Optional email address.'),
            'address' => $schema->string()->max(1000)->description('Optional billing address.'),
            'gst_number' => $schema->string()->max(50)->description('Optional GSTIN number for B2B billing.'),
        ];
    }

    public function handle(Request $request, ClientService $clientService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'gst_number' => ['nullable', 'string', 'max:50'],
        ]);

        $client = $clientService->createClient($validated);

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_client',
            "Created client {$client->name} (ID {$client->id}) via MCP.",
            'client',
            $client->id,
            $client->name,
            null,
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Client {$client->name} (ID {$client->id}) created successfully.",
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'company_name' => $client->company_name,
                'phone' => $client->phone,
                'email' => $client->email,
                'address' => $client->address,
                'gst_number' => $client->gst_number,
            ],
        ]);
    }
}
