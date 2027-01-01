<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Client;
use App\Models\EventLog;
use App\Models\GstRate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdvanceService
{
    protected PeriodLockService $periodLockService;

    public function __construct(
        protected ZohoBooksService $zohoBooksService,
        ?PeriodLockService $periodLockService = null,
    ) {
        $this->periodLockService = $periodLockService ?? new PeriodLockService();
    }

    /**
     * Generate the next unique receipt voucher number in RV-YYMM-NNNN format using the max sequence for that month.
     */
    public function generateNextReceiptNumber(?string $receiptDate = null): string
    {
        $ym = $receiptDate ? Carbon::parse($receiptDate)->format('ym') : date('ym');
        $prefix = 'RV-' . $ym . '-';

        $maxSeq = 0;
        $existingNumbers = Advance::where('receipt_number', 'like', $prefix . '%')->pluck('receipt_number');
        $prefixLen = strlen($prefix);

        foreach ($existingNumbers as $number) {
            $suffix = substr((string) $number, $prefixLen);
            if ($suffix !== '' && ctype_digit($suffix)) {
                $seq = (int) $suffix;
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = $maxSeq + 1;

        do {
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = Advance::where('receipt_number', $candidate)->exists();
            $nextSeq++;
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
        $this->periodLockService->assertNotLocked($data['date'] ?? null, 'record advance');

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
                'receipt_number' => $data['receipt_number'] ?? $this->generateNextReceiptNumber($data['date'] ?? null),
                'date' => $data['date'],
                'booking_date' => $data['booking_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'guest_phone' => isset($data['guest_phone']) && trim((string) $data['guest_phone']) !== '' ? trim((string) $data['guest_phone']) : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'source' => isset($data['source']) && trim((string) $data['source']) !== '' ? trim((string) $data['source']) : 'Direct',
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
     * Update an existing advance (partial updates supported), recompute GST breakdown, and optionally sync to Zoho Books.
     */
    public function updateAdvance(Advance $advance, array $data, bool $autoSyncZoho = true): Advance
    {
        $updated = DB::transaction(function () use ($advance, $data): Advance {
            $advance->load(['rooms', 'client', 'gstRate']);

            if (($advance->status ?? 'active') === 'cancelled') {
                throw new InvalidArgumentException('Cannot edit a cancelled advance.');
            }

            $this->periodLockService->assertNotLocked($advance->date, 'edit advance ' . ($advance->receipt_number ?: "#{$advance->id}"));

            $clientId = array_key_exists('client_id', $data)
                ? (!empty($data['client_id']) ? (int) $data['client_id'] : null)
                : ($advance->client_id ? (int) $advance->client_id : null);

            $customerName = array_key_exists('customer_name', $data)
                ? trim((string) ($data['customer_name'] ?? ''))
                : (string) $advance->customer_name;

            if ($clientId && $customerName === '') {
                $customerName = (string) Client::findOrFail($clientId)->name;
            }

            if ($customerName === '') {
                throw new InvalidArgumentException('Specify either client_id or customer_name.');
            }

            $date = (array_key_exists('date', $data) && !empty($data['date']))
                ? $data['date']
                : $advance->date;
            $this->periodLockService->assertNotLocked($date, 'move advance ' . ($advance->receipt_number ?: "#{$advance->id}"));
            $bookingDate = array_key_exists('booking_date', $data)
                ? ($data['booking_date'] ?: null)
                : $advance->booking_date;
            $checkOutDate = array_key_exists('check_out_date', $data)
                ? ($data['check_out_date'] ?: null)
                : $advance->check_out_date;

            if ($bookingDate && $checkOutDate && $checkOutDate < $bookingDate) {
                throw new InvalidArgumentException('check_out_date must be on or after booking_date.');
            }

            $guestPhone = array_key_exists('guest_phone', $data)
                ? (trim((string) ($data['guest_phone'] ?? '')) !== '' ? trim((string) $data['guest_phone']) : null)
                : $advance->guest_phone;
            $notes = array_key_exists('notes', $data)
                ? (trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null)
                : $advance->notes;
            $source = array_key_exists('source', $data)
                ? (trim((string) ($data['source'] ?? '')) !== '' ? trim((string) $data['source']) : null)
                : $advance->source;

            $gstRateId = array_key_exists('gst_rate_id', $data)
                ? (!empty($data['gst_rate_id']) ? (int) $data['gst_rate_id'] : null)
                : ($advance->gst_rate_id ? (int) $advance->gst_rate_id : null);
            $gstRate = $gstRateId ? GstRate::findOrFail($gstRateId) : null;

            $amount = (array_key_exists('amount', $data) && $data['amount'] !== null && $data['amount'] !== '')
                ? round((float) $data['amount'], 2)
                : round((float) $advance->amount, 2);

            if ($amount < 0.01) {
                throw new InvalidArgumentException('Advance amount must be at least 0.01.');
            }

            $paymentMethodId = array_key_exists('payment_method_id', $data)
                ? (!empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null)
                : ($advance->payment_method_id ? (int) $advance->payment_method_id : null);

            $isConsumedOrApplied = $advance->is_consumed
                || ($advance->status ?? 'active') === 'consumed'
                || !empty($advance->zoho_applied_at);
            $oldGstRateId = $advance->gst_rate_id ? (int) $advance->gst_rate_id : null;
            $oldClientId = $advance->client_id ? (int) $advance->client_id : null;

            if (
                $isConsumedOrApplied
                && (abs($amount - round((float) $advance->amount, 2)) > 0.009 || $gstRateId !== $oldGstRateId || $clientId !== $oldClientId)
            ) {
                throw new InvalidArgumentException('Cannot change amount, GST rate, or client on an advance that has already been consumed by an invoice. Unlink it from the invoice first.');
            }

            $breakdown = $this->computeGstBreakdown($amount, $gstRate);

            $advance->update([
                'receipt_number' => $advance->receipt_number ?: $this->generateNextReceiptNumber($date),
                'date' => $date,
                'booking_date' => $bookingDate,
                'check_out_date' => $checkOutDate,
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'guest_phone' => $guestPhone,
                'notes' => $notes,
                'source' => $source,
                'amount' => $amount,
                'gst_rate_id' => $gstRateId,
                'taxable_amount' => $breakdown['taxable_amount'],
                'gst_amount' => $breakdown['gst_amount'],
                'payment_method_id' => $paymentMethodId,
            ]);

            if (array_key_exists('room_ids', $data)) {
                $roomIds = array_values(array_unique(array_map('intval', $data['room_ids'] ?? [])));
                if ($roomIds === []) {
                    throw new InvalidArgumentException('Specify at least one room via room_ids or room_numbers.');
                }
                $advance->rooms()->sync($roomIds);
            }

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
     * Atomically update multiple booking advances in a single transaction, then optionally sync unapplied advances to Zoho Books.
     *
     * @param  array<int, array{advance: Advance, data: array<string, mixed>}>  $updates
     * @return array<int, Advance>
     */
    public function updateAdvancesBatch(array $updates, bool $autoSyncZoho = true): array
    {
        $updated = DB::transaction(function () use ($updates): array {
            $results = [];
            foreach ($updates as $entry) {
                $results[] = $this->updateAdvance($entry['advance'], $entry['data'], false);
            }

            return $results;
        });

        if (!$autoSyncZoho) {
            return $updated;
        }

        $synced = [];
        foreach ($updated as $adv) {
            if (empty($adv->zoho_payment_id)) {
                $this->zohoBooksService->tryAutoSyncAdvance($adv);
                $synced[] = $adv->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
            } elseif (!$adv->is_consumed && empty($adv->zoho_applied_at) && ($adv->status ?? 'active') !== 'cancelled') {
                $this->zohoBooksService->tryAutoSyncAdvanceUpdate($adv);
                $synced[] = $adv->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
            } else {
                $synced[] = $adv;
            }
        }

        return $synced;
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

        $this->periodLockService->assertNotLocked($advance->date, 'cancel advance ' . ($advance->receipt_number ?: "#{$advance->id}"));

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
