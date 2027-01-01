<?php

namespace App\Mcp\Tools;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class AimsTool extends Tool
{
    /**
     * Resolve the authenticated DLHR AIMS user from the MCP request.
     */
    protected function resolveUser(Request $request): ?User
    {
        $user = $request->user() ?? $request->user('api');

        return $user instanceof User ? $user : null;
    }

    /**
     * Ensure the caller is authenticated as an application User.
     */
    protected function requireUser(Request $request): User|Response
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return Response::error('Unauthenticated.');
        }

        return $user;
    }

    /**
     * Ensure the caller is authenticated and permitted to create/modify operational records.
     */
    protected function requireWritableUser(Request $request): User|Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (!$user->canWriteOperations()) {
            return Response::error('Forbidden: your role is read-only and cannot create or modify records.');
        }

        return $user;
    }

    /**
     * Ensure the caller is authenticated and permitted to view financial reports/totals.
     */
    protected function requireReportsUser(Request $request): User|Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (!$user->canViewReports()) {
            return Response::error('Forbidden: only Admin and CA users can access financial reports.');
        }

        return $user;
    }

    /**
     * Return structured JSON as a formatted text response for LLM consumption.
     */
    protected function jsonResponse(array $payload): Response
    {
        return Response::text((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Serialize an Invoice model consistently for MCP responses.
     */
    protected function serializeInvoice(Invoice $invoice, bool $includeLineDetails = true): array
    {
        $data = [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date,
            'check_in_date' => $invoice->check_in_date,
            'check_out_date' => $invoice->check_out_date,
            'client_id' => $invoice->client_id,
            'client_name' => $invoice->client_display_name,
            'taxable_amount' => round((float) $invoice->taxable_amount, 2),
            'gst_amount' => round((float) $invoice->gst_amount, 2),
            'igst_amount' => round((float) ($invoice->igst_amount ?? 0), 2),
            'source' => $invoice->source,
            'adjustment' => round((float) ($invoice->adjustment ?? 0), 2),
            'total_amount' => round((float) $invoice->total_amount, 2),
            'advance_paid' => round((float) ($invoice->advance_paid ?? 0), 2),
            'payment_amount' => round((float) ($invoice->payment_amount ?? 0), 2),
            'payment_method_id' => $invoice->payment_method_id,
            'payment_date' => $invoice->payment_date,
            'split_payment_amount' => $invoice->split_payment_amount !== null ? round((float) $invoice->split_payment_amount, 2) : null,
            'split_payment_method_id' => $invoice->split_payment_method_id,
            'balance_due' => round((float) $invoice->balance_due, 2),
            'status' => $invoice->isCancelled() ? 'cancelled' : (((float) $invoice->balance_due) <= 0.009 ? 'paid' : 'unpaid'),
            'invoice_status' => $invoice->status ?? 'active',
            'cancelled_at' => $invoice->cancelled_at instanceof \DateTimeInterface ? $invoice->cancelled_at->toIso8601String() : $invoice->cancelled_at,
            'cancel_reason' => $invoice->cancel_reason,
            'zoho_synced' => !empty($invoice->zoho_invoice_id) && empty($invoice->zoho_sync_error),
            'zoho_invoice_id' => $invoice->zoho_invoice_id,
            'zoho_sync_error' => $invoice->zoho_sync_error,
            'view_url' => route('invoices.show', $invoice),
            'pdf_url' => route('invoices.download', $invoice),
        ];

        if ($includeLineDetails) {
            $data['customer_notes'] = $invoice->customer_notes;
            $data['items'] = $invoice->items->map(fn ($item) => [
                'id' => $item->id,
                'item_type' => $item->isAddon() ? 'addon' : 'room',
                'room_id' => $item->room_id,
                'room_number' => $item->room?->room_number,
                'room_type' => $item->room?->room_type,
                'description' => $item->description,
                'sac_code' => $item->sac_code ?: '996311',
                'nights' => (int) $item->nights,
                'base_rate' => round((float) $item->base_rate, 2),
                'discount_type' => $item->discount_type,
                'discount_value' => $item->discount_value !== null ? round((float) $item->discount_value, 2) : null,
                'gst_rate_id' => $item->gst_rate_id,
                'gst_rate_percentage' => $item->gstRate ? (float) $item->gstRate->rate_percentage : null,
                'taxable_amount' => round((float) $item->amount, 2),
                'cgst' => round((float) $item->cgst, 2),
                'sgst' => round((float) $item->sgst, 2),
                'igst' => round((float) ($item->igst ?? 0), 2),
                'total' => round((float) $item->total, 2),
            ])->values()->all();

            $data['subsequent_payments'] = $invoice->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => round((float) $payment->amount, 2),
                'payment_date' => $payment->payment_date,
                'payment_method_id' => $payment->payment_method_id,
                'payment_method' => $payment->account?->name,
                'notes' => $payment->notes,
                'receipt_url' => route('invoices.payments.receipt', [$invoice, $payment]),
            ])->values()->all();

            if ($invoice->relationLoaded('advances')) {
                $data['applied_advances'] = $invoice->advances->map(fn ($advance) => [
                    'id' => $advance->id,
                    'receipt_number' => $advance->receipt_number,
                    'amount' => round((float) $advance->amount, 2),
                    'date' => $advance->date,
                    'zoho_applied_at' => $advance->zoho_applied_at,
                ])->values()->all();
            }
        }

        return $data;
    }

    /**
     * Serialize an Advance model consistently for MCP responses.
     */
    protected function serializeAdvance(Advance $advance): array
    {
        return [
            'id' => $advance->id,
            'receipt_number' => $advance->receipt_number,
            'client_id' => $advance->client_id,
            'customer_name' => $advance->customer_name,
            'amount' => round((float) $advance->amount, 2),
            'gst_rate_id' => $advance->gst_rate_id,
            'taxable_amount' => $advance->taxable_amount !== null ? round((float) $advance->taxable_amount, 2) : null,
            'gst_amount' => $advance->gst_amount !== null ? round((float) $advance->gst_amount, 2) : null,
            'date' => $advance->date,
            'booking_date' => $advance->booking_date,
            'check_out_date' => $advance->check_out_date,
            'guest_phone' => $advance->guest_phone,
            'source' => $advance->source,
            'notes' => $advance->notes,
            'status' => $advance->status ?? ($advance->is_consumed ? 'consumed' : 'active'),
            'payment_method_id' => $advance->payment_method_id,
            'payment_method' => $advance->paymentMethod?->name,
            'rooms' => $advance->rooms->map(fn ($r) => [
                'id' => $r->id,
                'room_number' => $r->room_number,
                'room_type' => $r->room_type,
            ])->values()->all(),
            'is_consumed' => (bool) $advance->is_consumed,
            'zoho_synced' => !empty($advance->zoho_payment_id) && empty($advance->zoho_sync_error),
            'zoho_payment_id' => $advance->zoho_payment_id,
            'zoho_sync_error' => $advance->zoho_sync_error,
            'receipt_url' => route('advances.receipt', $advance),
        ];
    }

    /**
     * Serialize an Expense model consistently for MCP responses.
     */
    protected function serializeExpense(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'date' => $expense->date,
            'category_id' => $expense->expense_category_id,
            'category' => $expense->category?->name,
            'is_operational' => $expense->category ? (bool) $expense->category->is_operational : true,
            'vendor_name' => $expense->vendor_name,
            'vendor_gstin' => $expense->vendor_gstin,
            'invoice_reference' => $expense->invoice_reference,
            'amount' => round((float) $expense->amount, 2),
            'gst_amount' => round((float) ($expense->gst_amount ?? 0), 2),
            'payment_method_id' => $expense->payment_method_id,
            'payment_method' => $expense->paymentMethod?->name,
            'utr_number' => $expense->utr_number,
            'notes' => $expense->notes,
            'zoho_synced' => !empty($expense->zoho_expense_id) && empty($expense->zoho_sync_error),
            'zoho_expense_id' => $expense->zoho_expense_id,
            'zoho_sync_type' => $expense->zoho_sync_type,
            'zoho_sync_error' => $expense->zoho_sync_error,
        ];
    }

    /**
     * Resolve an array of room or non-room add-on line items into normalized service payloads.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     *
     * @throws InvalidArgumentException
     */
    protected function resolveLineItems(array $items): array
    {
        ksort($items);

        return array_values(array_map(function (array $item): array {
            $gstRate = $this->resolveGstRate(
                isset($item['gst_rate_id']) ? (int) $item['gst_rate_id'] : null,
                isset($item['gst_percentage']) ? (float) $item['gst_percentage'] : null,
            );

            $rawType = strtolower(trim((string) ($item['item_type'] ?? '')));
            $hasRoom = !empty($item['room_id']) || trim((string) ($item['room_number'] ?? '')) !== '';
            $isAddon = $rawType === 'addon' || (!$hasRoom && trim((string) ($item['description'] ?? '')) !== '');

            if ($isAddon) {
                $desc = trim((string) ($item['description'] ?? ''));
                if ($desc === '') {
                    throw new InvalidArgumentException('Add-on items must provide a description (e.g. Extra Bed, Campfire).');
                }
                if (!isset($item['base_rate'])) {
                    throw new InvalidArgumentException("Add-on item '{$desc}' must provide base_rate.");
                }

                return [
                    ...$item,
                    'item_type' => 'addon',
                    'room_id' => null,
                    'description' => $desc,
                    'sac_code' => trim((string) ($item['sac_code'] ?? '996311')) ?: '996311',
                    'gst_rate_id' => $gstRate->id,
                ];
            }

            $room = $this->resolveRoom(
                isset($item['room_id']) ? (int) $item['room_id'] : null,
                $item['room_number'] ?? null,
            );

            return [
                ...$item,
                'item_type' => 'room',
                'room_id' => $room->id,
                'sac_code' => trim((string) ($item['sac_code'] ?? '996311')) ?: '996311',
                'gst_rate_id' => $gstRate->id,
            ];
        }, $items));
    }

    /**
     * Resolve a Room by ID or human-friendly room number (e.g. "102" or "Room 102").
     *
     * @throws InvalidArgumentException
     */
    protected function resolveRoom(?int $roomId, ?string $roomNumber): Room
    {
        if ($roomId !== null) {
            return Room::find($roomId) ?? throw new InvalidArgumentException("Room ID {$roomId} not found.");
        }

        $needle = trim((string) preg_replace('/^room\s+/i', '', trim((string) $roomNumber)));
        if ($needle === '') {
            throw new InvalidArgumentException('Each item must specify either room_id or room_number.');
        }

        $rooms = Room::orderBy('room_number')->get();

        /** @var Room */
        return $this->matchNamedRecord(
            $rooms,
            $needle,
            fn (Room $r): string => (string) $r->room_number,
            'Room',
            $rooms->pluck('room_number')->all(),
        );
    }

    /**
     * Resolve a GstRate by ID or numeric percentage (e.g. 12 or 18).
     *
     * @throws InvalidArgumentException
     */
    protected function resolveGstRate(?int $gstRateId, ?float $gstPercentage): GstRate
    {
        if ($gstRateId !== null) {
            return GstRate::find($gstRateId) ?? throw new InvalidArgumentException("GST rate ID {$gstRateId} not found.");
        }

        if ($gstPercentage === null) {
            throw new InvalidArgumentException('Each item must specify either gst_rate_id or gst_percentage.');
        }

        $rates = GstRate::orderBy('rate_percentage')->get();
        $matches = $rates->filter(fn (GstRate $rate): bool => abs((float) $rate->rate_percentage - $gstPercentage) < 0.01)->values();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $available = $rates->map(fn (GstRate $r): string => "{$r->name} ({$r->rate_percentage}%)")->implode(', ');

        if ($matches->count() > 1) {
            throw new InvalidArgumentException("Multiple GST rates match {$gstPercentage}%. Please specify gst_rate_id. Available: {$available}.");
        }

        throw new InvalidArgumentException("GST rate {$gstPercentage}% not found. Available: {$available}.");
    }

    /**
     * Resolve an Account ID by numeric ID or case-insensitive account name (e.g. "Cash", "UPI").
     *
     * @throws InvalidArgumentException
     */
    protected function resolveAccountId(?int $accountId, ?string $accountName): ?int
    {
        if ($accountId !== null) {
            $account = Account::find($accountId) ?? throw new InvalidArgumentException("Account ID {$accountId} not found.");

            return $account->id;
        }

        $needle = trim((string) $accountName);
        if ($needle === '') {
            return null;
        }

        $accounts = Account::orderBy('name')->get();

        /** @var Account $account */
        $account = $this->matchNamedRecord(
            $accounts,
            $needle,
            fn (Account $a): string => (string) $a->name,
            'Payment account',
            $accounts->pluck('name')->all(),
        );

        return $account->id;
    }

    /**
     * Resolve an ExpenseCategory by ID or case-insensitive name.
     *
     * @throws InvalidArgumentException
     */
    protected function resolveExpenseCategory(?int $categoryId, ?string $categoryName, User $user): ExpenseCategory
    {
        if ($categoryId !== null) {
            return ExpenseCategory::find($categoryId) ?? throw new InvalidArgumentException("Expense category ID {$categoryId} not found.");
        }

        $needle = trim((string) $categoryName);
        if ($needle === '') {
            throw new InvalidArgumentException('Provide either expense_category_id or category_name.');
        }

        $allCategories = ExpenseCategory::orderBy('name')->get();
        $visibleNames = ($user->canViewDrawings()
            ? $allCategories
            : $allCategories->where('is_operational', true)
        )->pluck('name')->values()->all();

        $normalizedNeedle = mb_strtolower($needle);
        $exact = $allCategories->filter(fn (ExpenseCategory $c): bool => mb_strtolower((string) $c->name) === $normalizedNeedle)->values();
        $candidates = $exact->isNotEmpty()
            ? $exact
            : $allCategories->filter(fn (ExpenseCategory $c): bool => str_contains(mb_strtolower((string) $c->name), $normalizedNeedle))->values();

        if ($candidates->count() > 1 && !$user->isAdmin()) {
            $candidates = $candidates->where('is_operational', true)->values();
        }

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        $available = implode(', ', $visibleNames);

        if ($candidates->count() > 1) {
            $matchedNames = $candidates->pluck('name')->implode(', ');
            throw new InvalidArgumentException("Ambiguous expense category '{$needle}' (matches: {$matchedNames}). Available: {$available}.");
        }

        throw new InvalidArgumentException("Expense category '{$needle}' not found. Available: {$available}.");
    }

    /**
     * Match a single Eloquent model by exact case-insensitive label first, then unique substring match.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @param  callable(Model): string  $labelExtractor
     * @param  array<int, string>  $availableLabels
     *
     * @throws InvalidArgumentException
     */
    private function matchNamedRecord(
        EloquentCollection $records,
        string $needle,
        callable $labelExtractor,
        string $entityLabel,
        array $availableLabels,
    ): Model {
        $normalizedNeedle = mb_strtolower($needle);
        $exact = $records->filter(fn (Model $record): bool => mb_strtolower($labelExtractor($record)) === $normalizedNeedle)->values();

        $matches = $exact->isNotEmpty()
            ? $exact
            : $records->filter(fn (Model $record): bool => str_contains(mb_strtolower($labelExtractor($record)), $normalizedNeedle))->values();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $available = implode(', ', $availableLabels);

        if ($matches->count() > 1) {
            $matchedLabels = $matches->map($labelExtractor)->implode(', ');
            throw new InvalidArgumentException("Ambiguous {$entityLabel} '{$needle}' (matches: {$matchedLabels}). Available: {$available}.");
        }

        throw new InvalidArgumentException("{$entityLabel} '{$needle}' not found. Available: {$available}.");
    }
}
