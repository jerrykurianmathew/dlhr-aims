<?php

namespace App\Mcp\Tools;

use App\Models\Expense;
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
class ListExpensesTool extends AimsTool
{
    protected string $name = 'list_expenses';

    protected string $title = 'List Expenses';

    protected string $description = 'List expenses filtered by date range, category_id, or search text (notes, UTR number, or category name). Non-operational drawings are automatically hidden for managers.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->description('Optional start date (YYYY-MM-DD).'),
            'end_date' => $schema->string()->description('Optional end date (YYYY-MM-DD).'),
            'category_id' => $schema->integer()->min(1)->description('Optional expense category ID.'),
            'search' => $schema->string()->max(255)->description('Optional search text matching notes, UTR number, or category name.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Maximum number of expenses to return (1-50, default 20).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 20);

        $query = Expense::with(['category', 'paymentMethod'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        if (!$user->canViewDrawings()) {
            $query->whereHas('category', fn ($q) => $q->where('is_operational', true));
        }

        if (!empty($validated['start_date'])) {
            $query->whereDate('date', '>=', $validated['start_date']);
        }
        if (!empty($validated['end_date'])) {
            $query->whereDate('date', '<=', $validated['end_date']);
        }
        if (!empty($validated['category_id'])) {
            $query->where('expense_category_id', $validated['category_id']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('notes', 'like', "%{$search}%")
                    ->orWhere('utr_number', 'like', "%{$search}%")
                    ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $expenses = $query->limit($limit)->get();

        return $this->jsonResponse([
            'count' => $expenses->count(),
            'expenses' => $expenses->map(fn (Expense $expense) => [
                'id' => $expense->id,
                'date' => $expense->date,
                'category_id' => $expense->expense_category_id,
                'category' => $expense->category?->name,
                'is_operational' => $expense->category ? (bool) $expense->category->is_operational : true,
                'amount' => round((float) $expense->amount, 2),
                'payment_method_id' => $expense->payment_method_id,
                'payment_method' => $expense->paymentMethod?->name,
                'utr_number' => $expense->utr_number,
                'notes' => $expense->notes,
            ])->values()->all(),
        ]);
    }
}
