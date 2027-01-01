<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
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
class CreateExpensesTool extends AimsTool
{
    protected string $name = 'create_expenses';

    protected string $title = 'Create Expenses (Batch)';

    protected string $description = 'Record 1 to 50 operational expenses (or, for Admin users only, non-operational owner drawings with a mandatory UTR reference number) atomically in a single call. Preferred whenever recording multiple expenses at once.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'expenses' => $schema->array()
                ->items($schema->object([
                    'expense_category_id' => $schema->integer()->min(1)->description('Expense category ID (provide either expense_category_id or category_name).'),
                    'category_name' => $schema->string()->max(255)->description('Expense category name such as "Electricity", "Housekeeping", or "Maintenance" (provide either category_name or expense_category_id).'),
                    'amount' => $schema->number()->min(0.01)->description('Gross expense bill amount in INR (minimum 0.01).')->required(),
                    'vendor_name' => $schema->string()->max(255)->description('Optional vendor/supplier name for GST ITC tracking.'),
                    'vendor_gstin' => $schema->string()->max(20)->description('Optional vendor GSTIN for GSTR-3B Table 4 ITC.'),
                    'invoice_reference' => $schema->string()->max(100)->description('Optional vendor bill/invoice number.'),
                    'gst_amount' => $schema->number()->min(0)->description('Optional Input GST (ITC) included in the bill amount.'),
                    'date' => $schema->string()->description('Expense date in YYYY-MM-DD format (defaults to today).'),
                    'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
                    'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
                    'utr_number' => $schema->string()->max(100)->description('Bank UTR / reference number (mandatory for non-operational owner drawings).'),
                    'notes' => $schema->string()->max(2000)->description('Optional description or remarks.'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(50)
                ->description('Array of 1 to 50 expenses to record atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, ExpenseService $expenseService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $rawExpenses = $request->get('expenses');
        if (is_array($rawExpenses)) {
            $today = date('Y-m-d');
            $normalized = array_map(
                fn ($item) => is_array($item) && empty($item['date']) ? [...$item, 'date' => $today] : $item,
                $rawExpenses,
            );
            $request->merge(['expenses' => $normalized]);
        }

        $validated = $request->validate([
            'expenses' => ['required', 'array', 'min:1', 'max:50'],
            'expenses.*.expense_category_id' => ['nullable', 'integer', 'exists:expense_categories,id'],
            'expenses.*.category_name' => ['nullable', 'string', 'max:255'],
            'expenses.*.amount' => ['required', 'numeric', 'min:0.01'],
            'expenses.*.vendor_name' => ['nullable', 'string', 'max:255'],
            'expenses.*.vendor_gstin' => ['nullable', 'string', 'max:20'],
            'expenses.*.invoice_reference' => ['nullable', 'string', 'max:100'],
            'expenses.*.gst_amount' => ['nullable', 'numeric', 'min:0'],
            'expenses.*.date' => ['required', 'date_format:Y-m-d'],
            'expenses.*.payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'expenses.*.payment_method' => ['nullable', 'string', 'max:255'],
            'expenses.*.utr_number' => ['nullable', 'string', 'max:100'],
            'expenses.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $resolved = [];
        try {
            foreach (array_values($validated['expenses']) as $index => $item) {
                $position = $index + 1;
                try {
                    $category = $this->resolveExpenseCategory(
                        isset($item['expense_category_id']) ? (int) $item['expense_category_id'] : null,
                        $item['category_name'] ?? null,
                        $user,
                    );
                    $item['expense_category_id'] = $category->id;
                    $item['payment_method_id'] = $this->resolveAccountId(
                        isset($item['payment_method_id']) ? (int) $item['payment_method_id'] : null,
                        $item['payment_method'] ?? null,
                    );
                } catch (AuthorizationException|InvalidArgumentException $e) {
                    $errorMsg = "Expense #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.create_expenses', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }

                $resolved[] = $item;
            }

            $expenses = $expenseService->createExpensesBatch($resolved, $user);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_expenses', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $totalAmount = 0.0;
        $serialized = array_map(function ($expense) use (&$totalAmount): array {
            $amount = round((float) $expense->amount, 2);
            $totalAmount += $amount;

            return $this->serializeExpense($expense);
        }, $expenses);

        $count = count($serialized);

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_expenses',
            "Recorded {$count} " . ($count === 1 ? 'expense' : 'expenses') . ' (Total: ₹' . number_format($totalAmount, 2) . ') via MCP.',
            null,
            null,
            null,
            [
                'count' => $count,
                'total_amount' => round($totalAmount, 2),
                'expense_ids' => array_column($serialized, 'id'),
            ],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "{$count} " . ($count === 1 ? 'expense' : 'expenses') . ' recorded successfully (Total: ₹' . number_format($totalAmount, 2) . ').',
            'count' => $count,
            'total_amount' => round($totalAmount, 2),
            'expenses' => $serialized,
        ]);
    }
}
