<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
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
class ListInvoicesTool extends AimsTool
{
    protected string $name = 'list_invoices';

    protected string $title = 'List Invoices';

    protected string $description = 'List or filter invoices by payment status (all, unpaid, paid), date range, or search text (invoice number or client name).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['all', 'unpaid', 'paid'])->description('Filter by payment status: all (default), unpaid (balance_due > 0), or paid (balance_due <= 0).'),
            'start_date' => $schema->string()->description('Optional start invoice_date (YYYY-MM-DD).'),
            'end_date' => $schema->string()->description('Optional end invoice_date (YYYY-MM-DD).'),
            'search' => $schema->string()->max(255)->description('Optional search text matching invoice_number or client name.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Maximum number of invoices to return (1-50, default 20).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'status' => ['nullable', 'in:all,unpaid,paid'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $status = $validated['status'] ?? 'all';
        $search = trim((string) ($validated['search'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 20);

        $query = Invoice::with('client')->orderBy('invoice_date', 'desc')->orderBy('id', 'desc');

        if ($status === 'unpaid') {
            $query->where('balance_due', '>', 0);
        } elseif ($status === 'paid') {
            $query->where('balance_due', '<=', 0);
        }

        if (!empty($validated['start_date'])) {
            $query->whereDate('invoice_date', '>=', $validated['start_date']);
        }
        if (!empty($validated['end_date'])) {
            $query->whereDate('invoice_date', '<=', $validated['end_date']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('company_name', 'like', "%{$search}%"));
            });
        }

        $invoices = $query->limit($limit)->get();

        return $this->jsonResponse([
            'count' => $invoices->count(),
            'invoices' => $invoices->map(fn (Invoice $invoice) => $this->serializeInvoice($invoice, false))->values()->all(),
        ]);
    }
}
