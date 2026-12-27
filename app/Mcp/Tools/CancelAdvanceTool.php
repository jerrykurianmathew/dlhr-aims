<?php

namespace App\Mcp\Tools;

use App\Models\Advance;
use App\Services\AdvanceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Throwable;

#[IsDestructive(true)]
#[IsOpenWorld(false)]
class CancelAdvanceTool extends AimsTool
{
    protected string $name = 'cancel_advance';

    protected string $title = 'Cancel Advance';

    protected string $description = 'Cancel an unconsumed booking advance (for no-shows or refunds). Deletes the linked Zoho Books customer payment by default unless delete_in_zoho is false.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'advance_id' => $schema->integer()->min(1)->description('Advance ID to cancel (provide either advance_id or receipt_number).'),
            'receipt_number' => $schema->string()->max(100)->description('Receipt voucher number such as "RV-2612-0088" (provide either receipt_number or advance_id).'),
            'reason' => $schema->string()->max(500)->description('Optional cancellation / refund reason recorded in notes and event log.'),
            'delete_in_zoho' => $schema->boolean()->description('If true, also deletes the linked advance customer payment in Zoho Books (default: true).'),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'advance_id' => ['nullable', 'integer', 'min:1', 'required_without:receipt_number'],
            'receipt_number' => ['nullable', 'string', 'max:100', 'required_without:advance_id'],
            'reason' => ['nullable', 'string', 'max:500'],
            'delete_in_zoho' => ['nullable', 'boolean'],
        ]);

        $advance = !empty($validated['advance_id'])
            ? Advance::find((int) $validated['advance_id'])
            : Advance::where('receipt_number', trim((string) $validated['receipt_number']))->first();

        if (!$advance) {
            return Response::error('Advance not found.');
        }

        $hadZohoId = $advance->zoho_payment_id;
        $deleteInZoho = array_key_exists('delete_in_zoho', $validated) && $validated['delete_in_zoho'] !== null
            ? (bool) $validated['delete_in_zoho']
            : true;

        try {
            $cancelled = $advanceService->cancelAdvance(
                $advance,
                $validated['reason'] ?? null,
                $deleteInZoho,
            );
        } catch (InvalidArgumentException|Throwable $e) {
            return Response::error($e->getMessage());
        }

        return $this->jsonResponse([
            'message' => 'Advance ' . ($cancelled->receipt_number ?: "#{$cancelled->id}") . ' cancelled.'
                . ($hadZohoId && !$deleteInZoho ? " Note: Zoho payment {$hadZohoId} still exists in Zoho Books." : ''),
            'advance' => [
                'id' => $cancelled->id,
                'receipt_number' => $cancelled->receipt_number,
                'customer_name' => $cancelled->customer_name,
                'amount' => round((float) $cancelled->amount, 2),
                'status' => $cancelled->status,
                'cancelled_at' => $cancelled->cancelled_at instanceof \DateTimeInterface
                    ? $cancelled->cancelled_at->format(DATE_ATOM)
                    : $cancelled->cancelled_at,
                'zoho_payment_id' => $cancelled->zoho_payment_id,
                'notes' => $cancelled->notes,
            ],
        ]);
    }
}
