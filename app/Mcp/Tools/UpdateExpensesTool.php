<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Models\Expense;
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
class UpdateExpensesTool extends AimsTool
{
    protected string $name = 'update_expenses';

    protected string $title = 'Update Expenses (Batch)';

    protected string $description = 'Update 1 to 50 existing expenses atomically in a single call. Each entry supports partial updates (pass expense_id plus only the fields to change) without touching omitted fields. Preferred whenever updating multiple expenses at once.';

    /**
     * @var array<int, string>
     */
    private const UPDATABLE_KEYS = [
        'date',
        'expense_category_id',
        'vendor_name',
        'vendor_gstin',
        'amount',
        'gst_amount',
        'payment_method_id',
        'utr_number',
        'invoice_reference',
        'notes',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'expenses' => $schema->array()
                ->items($schema->object([
                    'expense_id' => $schema->integer()->min(1)->description('Expense ID to update.')->required(),
                    'date' => $schema->string()->description('Optional expense date in YYYY-MM-DD format.'),
                    'expense_category_id' => $schema->integer()->min(1)->description('Optional expense category ID (or use category_name).'),
                    'category_name' => $schema->string()->max(255)->description('Optional expense category name.'),
                    'vendor_name' => $schema->string()->max(255)->description('Optional vendor/supplier name.'),
                    'vendor_gstin' => $schema->string()->max(20)->description('Optional vendor GSTIN.'),
                    'invoice_reference' => $schema->string()->max(100)->description('Optional vendor bill/invoice number.'),
                    'amount' => $schema->number()->min(0.01)->description('Optional gross bill amount in INR.'),
                    'gst_amount' => $schema->number()->min(0)->description('Optional Input GST (ITC) included in the bill.'),
                    'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
                    'payment_method' => $schema->string()->max(255)->description('Optional payment account name.'),
                    'utr_number' => $schema->string()->max(100)->description('Optional bank UTR / reference number.'),
                    'notes' => $schema->string()->max(2000)->description('Optional description or remarks.'),
                ])->withoutAdditionalProperties())
                ->min(1)
                ->max(50)
                ->description('Array of 1 to 50 partial expense updates to apply atomically.')
                ->required(),
        ];
    }

    public function handle(Request $request, ExpenseService $expenseService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'expenses' => ['required', 'array', 'min:1', 'max:50'],
            'expenses.*.expense_id' => ['required', 'integer', 'min:1'],
            'expenses.*.date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'expenses.*.expense_category_id' => ['sometimes', 'nullable', 'integer', 'exists:expense_categories,id'],
            'expenses.*.category_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expenses.*.vendor_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expenses.*.vendor_gstin' => ['sometimes', 'nullable', 'string', 'max:20'],
            'expenses.*.invoice_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'expenses.*.amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'expenses.*.gst_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'expenses.*.payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'expenses.*.payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expenses.*.utr_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'expenses.*.notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $resolvedUpdates = [];
        try {
            foreach (array_values($validated['expenses']) as $index => $entry) {
                $position = $index + 1;
                try {
                    $expense = Expense::with('category')->find((int) $entry['expense_id']);
                    if (!$expense) {
                        throw new InvalidArgumentException("Expense #{$entry['expense_id']} not found.");
                    }

                    $payload = [];
                    foreach (self::UPDATABLE_KEYS as $key) {
                        if (array_key_exists($key, $entry)) {
                            $payload[$key] = $entry[$key];
                        }
                    }

                    if (array_key_exists('expense_category_id', $entry) || array_key_exists('category_name', $entry)) {
                        $category = $this->resolveExpenseCategory(
                            isset($entry['expense_category_id']) ? (int) $entry['expense_category_id'] : null,
                            $entry['category_name'] ?? null,
                            $user,
                        );
                        $payload['expense_category_id'] = $category->id;
                    }

                    if (array_key_exists('payment_method_id', $entry) || array_key_exists('payment_method', $entry)) {
                        $payload['payment_method_id'] = $this->resolveAccountId(
                            isset($entry['payment_method_id']) ? (int) $entry['payment_method_id'] : null,
                            $entry['payment_method'] ?? null,
                        );
                    }

                    if ($payload === []) {
                        throw new InvalidArgumentException('Provide at least one field to update.');
                    }

                    $resolvedUpdates[] = ['expense' => $expense, 'data' => $payload];
                } catch (AuthorizationException|InvalidArgumentException $e) {
                    $errorMsg = "Expense #{$position}: " . $e->getMessage();
                    EventLog::record('mcp', 'error', 'mcp.update_expenses', $errorMsg, null, null, null, null, $user->id);

                    return Response::error($errorMsg);
                }
            }

            $updated = $expenseService->updateExpensesBatch($resolvedUpdates, $user);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_expenses', $e->getMessage(), null, null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $serialized = array_map(fn (Expense $e): array => $this->serializeExpense($e), $updated);
        $count = count($serialized);

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_expenses',
            "Updated {$count} " . ($count === 1 ? 'expense' : 'expenses') . ' via MCP.',
            null,
            null,
            null,
            ['count' => $count, 'expense_ids' => array_column($serialized, 'id')],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "{$count} " . ($count === 1 ? 'expense' : 'expenses') . ' updated successfully.',
            'count' => $count,
            'expenses' => $serialized,
        ]);
    }
}
