<?php

namespace App\Services;

use App\Models\Advance;
use Illuminate\Support\Facades\DB;

class AdvanceService
{
    /**
     * Create a booking advance and attach its associated rooms.
     */
    public function createAdvance(array $data): Advance
    {
        return DB::transaction(function () use ($data): Advance {
            $advance = Advance::create([
                'date' => $data['date'],
                'booking_date' => $data['booking_date'] ?? null,
                'customer_name' => $data['customer_name'],
                'amount' => (float) $data['amount'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
            ]);

            $advance->rooms()->sync(array_map('intval', $data['room_ids']));

            return $advance->load(['rooms', 'paymentMethod']);
        });
    }
}
