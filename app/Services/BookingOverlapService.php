<?php

namespace App\Services;

use App\Models\Advance;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BookingOverlapService
{
    /**
     * Find active (non-cancelled, non-consumed) advance bookings overlapping the requested rooms and date range.
     *
     * @param  array<int, int|string>  $roomIds
     * @return Collection<int, Advance>
     */
    public function findOverlaps(
        array $roomIds,
        ?string $bookingDate,
        ?string $checkOutDate = null,
        ?int $excludeAdvanceId = null,
    ): Collection {
        $roomIds = array_values(array_unique(array_filter(array_map('intval', $roomIds))));
        if ($roomIds === [] || !$bookingDate) {
            return collect();
        }

        $start = Carbon::parse($bookingDate)->toDateString();
        $end = $checkOutDate && Carbon::parse($checkOutDate)->gt(Carbon::parse($start))
            ? Carbon::parse($checkOutDate)->toDateString()
            : Carbon::parse($start)->addDay()->toDateString();

        return Advance::with(['rooms:id,room_number', 'room:id,room_number'])
            ->where('is_consumed', false)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->when($excludeAdvanceId !== null, fn ($q) => $q->where('id', '!=', $excludeAdvanceId))
            ->whereNotNull('booking_date')
            ->where(function ($q) use ($roomIds) {
                $q->whereHas('rooms', fn ($rq) => $rq->whereIn('rooms.id', $roomIds))
                    ->orWhereIn('room_id', $roomIds);
            })
            ->get()
            ->filter(function (Advance $adv) use ($start, $end): bool {
                $aStart = Carbon::parse($adv->booking_date)->toDateString();
                $aEnd = $adv->check_out_date && Carbon::parse($adv->check_out_date)->gt(Carbon::parse($aStart))
                    ? Carbon::parse($adv->check_out_date)->toDateString()
                    : Carbon::parse($aStart)->addDay()->toDateString();

                return $aStart < $end && $aEnd > $start;
            })
            ->values();
    }
}
