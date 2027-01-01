<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Models\Expense;
use App\Services\ExpenseService;
use App\Services\ZohoBooksService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class UpdateExpenseTool extends AimsTool
{
    protected string $name = 'update_expense';

    protected string $title = 'Update Expense';

    protected string $description = 'Update an existing expense (partial updates supported). Pass expense_id plus ONLY the fields to change (e.g. date, category_name, amount, gst_amount, vendor_name, vendor_gstin, invoice_reference, payment_method, utr_number, or notes). Automatically pushes edits to Zoho Books when auto-sync is enabled. For updating multiple expenses at once, use update_expenses instead.';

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
            'expense_id' => $schema->integer()->min(1)->description('Expense ID to update.')->required(),
            'date' => $schema->string()->description('Optional expense date in YYYY-MM-DD format.'),
            'expense_category_id' => $schema->integer()->min(1)->description('Optional expense category ID (or use category_name).'),
            'category_name' => $schema->string()->max(255)->description('Optional expense category name (e.g. "Electricity", "Maintenance").'),
            'vendor_name' => $schema->string()->max(255)->description('Optional vendor/supplier name for GST ITC tracking.'),
            'vendor_gstin' => $schema->string()->max(20)->description('Optional vendor GSTIN for GSTR-3B Table 4 ITC.'),
            'invoice_reference' => $schema->string()->max(100)->description('Optional vendor bill/invoice number.'),
            'amount' => $schema->number()->min(0.01)->description('Optional gross bill amount in INR.'),
            'gst_amount' => $schema->number()->min(0)->description('Optional Input GST (ITC) included in the bill amount.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
            'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
            'utr_number' => $schema->string()->max(100)->description('Optional bank UTR / reference number.'),
            'notes' => $schema->string()->max(2000)->description('Optional description or remarks.'),
        ];
    }

    public function handle(Request $request, ExpenseService $expenseService, ZohoBooksService $zohoBooksService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'expense_id' => ['required', 'integer', 'min:1'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'expense_category_id' => ['sometimes', 'nullable', 'integer', 'exists:expense_categories,id'],
            'category_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vendor_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vendor_gstin' => ['sometimes', 'nullable', 'string', 'max:20'],
            'invoice_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'gst_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'payment_method_id' => ['sometimes', 'nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:255'],
            'utr_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $expense = Expense::with('category')->find((int) $validated['expense_id']);
        if (!$expense) {
            return Response::error("Expense #{$validated['expense_id']} not found.");
        }

        $payload = [];
        foreach (self::UPDATABLE_KEYS as $key) {
            if (array_key_exists($key, $validated)) {
                $payload[$key] = $validated[$key];
            }
        }

        try {
            if (array_key_exists('expense_category_id', $validated) || array_key_exists('category_name', $validated)) {
                $category = $this->resolveExpenseCategory(
                    isset($validated['expense_category_id']) ? (int) $validated['expense_category_id'] : null,
                    $validated['category_name'] ?? null,
                    $user,
                );
                $payload['expense_category_id'] = $category->id;
            }

            if (array_key_exists('payment_method_id', $validated) || array_key_exists('payment_method', $validated)) {
                $payload['payment_method_id'] = $this->resolveAccountId(
                    isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                    $validated['payment_method'] ?? null,
                );
            }

            if ($payload === []) {
                return Response::error('Provide at least one field to update.');
            }

            $updated = $expenseService->updateExpense($expense, $payload, $user);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.update_expense', $e->getMessage(), 'expense', $expense->id, "Expense #{$expense->id}", null, $user->id);

            return Response::error($e->getMessage());
        }

        $zohoNote = '';
        if (!empty($updated->zoho_expense_id) && $zohoBooksService->isAutoSyncEnabled()) {
            $zohoNote = empty($updated->zoho_sync_error)
                ? ' Also updated in Zoho Books.'
                : ' Zoho Books update warning: ' . $updated->zoho_sync_error;
        }

        EventLog::record(
            'mcp',
            'success',
            'mcp.update_expense',
            "Updated Expense #{$updated->id} via MCP.{$zohoNote}",
            'expense',
            $updated->id,
            "Expense #{$updated->id} ({$updated->category?->name})",
            ['fields' => array_keys($payload), 'amount' => round((float) $updated->amount, 2)],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Expense #{$updated->id} updated successfully.{$zohoNote}",
            'expense' => $this->serializeExpense($updated),
        ]);
    }
}
