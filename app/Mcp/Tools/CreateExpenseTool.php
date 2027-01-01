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
class CreateExpenseTool extends AimsTool
{
    protected string $name = 'create_expense';

    protected string $title = 'Create Expense';

    protected string $description = 'Record an operational expense (or, for Admin users only, a non-operational owner drawing with a mandatory UTR reference number). For recording multiple expenses at once, use create_expenses instead.';

    public function schema(JsonSchema $schema): array
    {
        return [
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
            'expense_category_id' => ['nullable', 'integer', 'exists:expense_categories,id', 'required_without:category_name'],
            'category_name' => ['nullable', 'string', 'max:255', 'required_without:expense_category_id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'vendor_gstin' => ['nullable', 'string', 'max:20'],
            'invoice_reference' => ['nullable', 'string', 'max:100'],
            'gst_amount' => ['nullable', 'numeric', 'min:0'],
            'date' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['nullable', 'string', 'max:255'],
            'utr_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $category = $this->resolveExpenseCategory(
                isset($validated['expense_category_id']) ? (int) $validated['expense_category_id'] : null,
                $validated['category_name'] ?? null,
                $user,
            );
            $validated['expense_category_id'] = $category->id;
            $validated['payment_method_id'] = $this->resolveAccountId(
                isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                $validated['payment_method'] ?? null,
            );

            $expense = $expenseService->createExpense($validated, $user);
        } catch (AuthorizationException|InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_expense', $e->getMessage(), 'expense', null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_expense',
            "Recorded Expense #{$expense->id} (₹" . number_format((float) $expense->amount, 2) . " under {$expense->category?->name}) via MCP.",
            'expense',
            $expense->id,
            "Expense #{$expense->id} ({$expense->category?->name})",
            [
                'amount' => round((float) $expense->amount, 2),
                'date' => $expense->date,
                'utr_number' => $expense->utr_number,
                'zoho_synced' => !empty($expense->zoho_expense_id) && empty($expense->zoho_sync_error),
                'zoho_expense_id' => $expense->zoho_expense_id,
            ],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Expense #{$expense->id} of ₹" . number_format((float) $expense->amount, 2) . " recorded under {$expense->category?->name}.",
            'expense' => $this->serializeExpense($expense),
        ]);
    }
}
