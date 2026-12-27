<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Client;
use App\Models\EventLog;
use App\Models\GstRate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdvanceService
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
    ) {}

    /**
     * Generate the next unique receipt voucher number in RV-YYMM-NNNN format.
     */
    public function generateNextReceiptNumber(): string
    {
        $latest = Advance::latest('id')->first();
        $nextId = $latest ? $latest->id + 1 : 1;

        do {
            $candidate = 'RV-' . date('ym') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $exists = Advance::where('receipt_number', $candidate)->exists();
            $nextId++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Back-calculate taxable value and GST from a tax-inclusive advance receipt amount.
     *
     * @return array{taxable_amount: float, gst_amount: float}
     */
    public function computeGstBreakdown(float $inclusiveAmount, ?GstRate $gstRate): array
    {
        $amount = round($inclusiveAmount, 2);
        $percentage = $gstRate ? (float) $gstRate->rate_percentage : 0.0;

        if ($percentage <= 0.0) {
            return [
                'taxable_amount' => $amount,
                'gst_amount' => 0.0,
            ];
        }

        $taxable = round($amount / (1 + ($percentage / 100)), 2);
        $gst = round($amount - $taxable, 2);

        return [
            'taxable_amount' => $taxable,
            'gst_amount' => $gst,
        ];
    }

    /**
     * Create a booking advance with GST breakdown, receipt voucher number, and attached rooms.
     */
    public function createAdvance(array $data, bool $autoSyncZoho = true): Advance
    {
        $advance = DB::transaction(function () use ($data): Advance {
            $clientId = !empty($data['client_id']) ? (int) $data['client_id'] : null;
            $customerName = trim((string) ($data['customer_name'] ?? ''));

            if ($clientId && $customerName === '') {
                $customerName = (string) Client::findOrFail($clientId)->name;
            }

            $gstRateId = !empty($data['gst_rate_id']) ? (int) $data['gst_rate_id'] : null;
            $gstRate = $gstRateId ? GstRate::findOrFail($gstRateId) : null;
            $amount = round((float) $data['amount'], 2);
            $breakdown = $this->computeGstBreakdown($amount, $gstRate);

            $advance = Advance::create([
                'receipt_number' => $data['receipt_number'] ?? $this->generateNextReceiptNumber(),
                'date' => $data['date'],
                'booking_date' => $data['booking_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'guest_phone' => isset($data['guest_phone']) && trim((string) $data['guest_phone']) !== '' ? trim((string) $data['guest_phone']) : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'source' => isset($data['source']) && trim((string) $data['source']) !== '' ? trim((string) $data['source']) : null,
                'amount' => $amount,
                'gst_rate_id' => $gstRateId,
                'taxable_amount' => $breakdown['taxable_amount'],
                'gst_amount' => $breakdown['gst_amount'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'status' => 'active',
                'is_consumed' => false,
            ]);

            $advance->rooms()->sync(array_map('intval', $data['room_ids']));

            return $advance;
        });

        if ($autoSyncZoho) {
            $this->zohoBooksService->tryAutoSyncAdvance($advance);
        }

        return $advance->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
    }

    /**
     * Atomically create multiple booking advances in a single transaction, then trigger Zoho auto-sync per advance.
     *
     * @param  array<int, array<string, mixed>>  $advancesData
     * @return array<int, Advance>
     */
    public function createAdvancesBatch(array $advancesData, bool $autoSyncZoho = true): array
    {
        $advances = DB::transaction(function () use ($advancesData): array {
            $created = [];
            foreach ($advancesData as $advanceData) {
                $created[] = $this->createAdvance($advanceData, false);
            }

            return $created;
        });

        if (!$autoSyncZoho) {
            return $advances;
        }

        $synced = [];
        foreach ($advances as $advance) {
            $this->zohoBooksService->tryAutoSyncAdvance($advance);
            $synced[] = $advance->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
        }

        return $synced;
    }

    /**
     * Update an existing advance and recompute its GST breakdown and voucher number if absent.
     */
    public function updateAdvance(Advance $advance, array $data, bool $autoSyncZoho = true): Advance
    {
        $updated = DB::transaction(function () use ($advance, $data): Advance {
            $clientId = !empty($data['client_id']) ? (int) $data['client_id'] : null;
            $customerName = trim((string) ($data['customer_name'] ?? ''));

            if ($clientId && $customerName === '') {
                $customerName = (string) Client::findOrFail($clientId)->name;
            }

            $gstRateId = !empty($data['gst_rate_id']) ? (int) $data['gst_rate_id'] : null;
            $gstRate = $gstRateId ? GstRate::findOrFail($gstRateId) : null;
            $amount = round((float) $data['amount'], 2);
            $breakdown = $this->computeGstBreakdown($amount, $gstRate);

            $advance->update([
                'receipt_number' => $advance->receipt_number ?: $this->generateNextReceiptNumber(),
                'date' => $data['date'],
                'booking_date' => $data['booking_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'guest_phone' => isset($data['guest_phone']) && trim((string) $data['guest_phone']) !== '' ? trim((string) $data['guest_phone']) : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'source' => isset($data['source']) && trim((string) $data['source']) !== '' ? trim((string) $data['source']) : null,
                'amount' => $amount,
                'gst_rate_id' => $gstRateId,
                'taxable_amount' => $breakdown['taxable_amount'],
                'gst_amount' => $breakdown['gst_amount'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
            ]);

            $advance->rooms()->sync(array_map('intval', $data['room_ids']));

            return $advance->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
        });

        if ($autoSyncZoho) {
            if (empty($updated->zoho_payment_id)) {
                $this->zohoBooksService->tryAutoSyncAdvance($updated);
            } elseif (!$updated->is_consumed && empty($updated->zoho_applied_at) && ($updated->status ?? 'active') !== 'cancelled') {
                $this->zohoBooksService->tryAutoSyncAdvanceUpdate($updated);
            }

            $updated = $updated->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
        }

        return $updated;
    }

    /**
     * Cancel an unconsumed booking advance (for no-shows/refunds). Optionally warns if already synced to Zoho Books.
     */
    public function cancelAdvance(Advance $advance, ?string $reason = null, bool $deleteInZoho = false): Advance
    {
        if ($advance->is_consumed || ($advance->status ?? 'active') === 'consumed') {
            throw new InvalidArgumentException('Cannot cancel an advance that has already been applied to an invoice.');
        }

        if (!empty($advance->zoho_applied_at)) {
            throw new InvalidArgumentException('Cannot cancel an advance that has already been applied in Zoho Books.');
        }

        if ($deleteInZoho && !empty($advance->zoho_payment_id)) {
            $this->zohoBooksService->deleteCustomerPayment((string) $advance->zoho_payment_id);
        }

        return DB::transaction(function () use ($advance, $reason, $deleteInZoho): Advance {
            $noteParts = array_filter([
                trim((string) ($advance->notes ?? '')),
                'Cancelled on ' . date('Y-m-d') . ($reason ? ': ' . trim($reason) : ''),
            ]);

            $updates = [
                'status' => 'cancelled',
                'is_consumed' => false,
                'cancelled_at' => now(),
                'notes' => implode("\n", $noteParts),
            ];

            if ($deleteInZoho) {
                $updates['zoho_payment_id'] = null;
                $updates['zoho_synced_at'] = null;
                $updates['zoho_sync_error'] = null;
            }

            $advance->update($updates);

            $label = $advance->receipt_number ?: "Advance #{$advance->id}";
            $hasZoho = !empty($advance->zoho_payment_id) && !$deleteInZoho;
            EventLog::record(
                'system',
                $hasZoho ? 'warning' : 'info',
                'advance.cancelled',
                "Cancelled {$label} ({$advance->customer_name})." . ($hasZoho ? ' Note: verify/refund the existing advance payment in Zoho Books.' : ''),
                'advance',
                $advance->id,
                "{$label} ({$advance->customer_name})",
                [
                    'reason' => $reason,
                    'deleted_in_zoho' => $deleteInZoho,
                    'zoho_payment_id' => $advance->zoho_payment_id,
                ]
            );

            return $advance->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
        });
    }
}
