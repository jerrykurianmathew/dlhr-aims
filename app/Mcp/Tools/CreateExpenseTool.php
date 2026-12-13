<?php

namespace App\Mcp\Tools;

use App\Services\ExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateExpenseTool extends AimsTool
{
    protected string $name = 'create_expense';

    protected string $title = 'Create Expense';

    protected string $description = 'Record an operational expense (or, for Admin users only, a non-operational owner drawing with a mandatory UTR reference number).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'expense_category_id' => $schema->integer()->min(1)->description('Expense category ID from get_reference_data.')->required(),
            'amount' => $schema->number()->min(0.01)->description('Expense amount in INR (minimum 0.01).')->required(),
            'date' => $schema->string()->description('Expense date in YYYY-MM-DD format (defaults to today).'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID from get_reference_data.'),
            'utr_number' => $schema->string()->max(100)->description('Bank UTR / reference number (mandatory for non-operational owner drawings).'),
            'notes' => $schema->string()->max(2000)->description('Optional description or remarks.'),
        ];
    }

    public function handle(Request $request, ExpenseService $expenseService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (empty($request->get('date'))) {
            $request->merge(['date' => date('Y-m-d')]);
        }

        $validated = $request->validate([
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'date' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $expense = $expenseService->createExpense($validated, $user);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        return $this->jsonResponse([
            'message' => "Expense #{$expense->id} of ₹" . number_format((float) $expense->amount, 2) . " recorded under {$expense->category?->name}.",
            'expense' => [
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
            ],
        ]);
    }
}
