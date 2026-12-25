<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Client;
use App\Models\GstRate;
use Illuminate\Support\Facades\DB;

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
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'amount' => $amount,
                'gst_rate_id' => $gstRateId,
                'taxable_amount' => $breakdown['taxable_amount'],
                'gst_amount' => $breakdown['gst_amount'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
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
     * Update an existing advance and recompute its GST breakdown and voucher number if absent.
     */
    public function updateAdvance(Advance $advance, array $data): Advance
    {
        return DB::transaction(function () use ($advance, $data): Advance {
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
                'client_id' => $clientId,
                'customer_name' => $customerName,
                'amount' => $amount,
                'gst_rate_id' => $gstRateId,
                'taxable_amount' => $breakdown['taxable_amount'],
                'gst_amount' => $breakdown['gst_amount'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
            ]);

            $advance->rooms()->sync(array_map('intval', $data['room_ids']));

            return $advance->fresh(['rooms', 'paymentMethod', 'client', 'gstRate']);
        });
    }
}
