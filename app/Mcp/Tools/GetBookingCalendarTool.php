<?php

namespace App\Mcp\Tools;

use App\Models\Advance;
use App\Models\Invoice;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetBookingCalendarTool extends AimsTool
{
    protected string $name = 'get_booking_calendar';

    protected string $title = 'Get Booking Calendar';

    protected string $description = 'Inspect room-by-date availability, active/consumed advances, invoiced stays, and any room booking overlaps across a date range.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->description('Start date in YYYY-MM-DD format (defaults to today).'),
            'end_date' => $schema->string()->description('Optional end date in YYYY-MM-DD format (overrides days).'),
            'days' => $schema->integer()->min(1)->max(60)->description('Number of days to inspect from start_date when end_date is omitted (default: 14).'),
            'room_number' => $schema->string()->max(50)->description('Optional room number filter such as "101".'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'room_number' => ['nullable', 'string', 'max:50'],
        ]);

        $start = !empty($validated['start_date'])
            ? Carbon::parse($validated['start_date'])->startOfDay()
            : Carbon::today()->startOfDay();
        $end = !empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])->startOfDay()
            : $start->copy()->addDays((int) ($validated['days'] ?? 14) - 1);

        if ($start->diffInDays($end) > 60) {
            $end = $start->copy()->addDays(60);
        }

        $roomsQuery = Room::orderBy('room_number');
        if (!empty($validated['room_number'])) {
            $needle = trim((string) preg_replace('/^room\s+/i', '', trim((string) $validated['room_number'])));
            $roomsQuery->where('room_number', $needle);
        }
        $rooms = $roomsQuery->get();

        $advances = Advance::with(['rooms:id', 'room:id'])
            ->whereNotNull('booking_date')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereDate('booking_date', '<=', $end->toDateString())
            ->where(function ($q) use ($start) {
                $q->where(fn ($i) => $i->whereNotNull('check_out_date')->whereDate('check_out_date', '>', $start->toDateString()))
                    ->orWhere(fn ($i) => $i->whereNull('check_out_date')->whereDate('booking_date', '>=', $start->toDateString()));
            })
            ->get();

        $consumedInvoiceIds = $advances->pluck('invoice_id')->filter()->unique()->all();
        $grid = [];

        foreach ($advances as $adv) {
            $roomIds = $adv->rooms->pluck('id')->all();
            if ($roomIds === [] && $adv->room_id) {
                $roomIds = [(int) $adv->room_id];
            }

            $checkIn = Carbon::parse($adv->booking_date)->startOfDay();
            $lastNight = $adv->check_out_date && Carbon::parse($adv->check_out_date)->gt($checkIn)
                ? Carbon::parse($adv->check_out_date)->subDay()->startOfDay()
                : $checkIn->copy();

            $cursor = $checkIn->copy()->max($start);
            $limit = $lastNight->copy()->min($end);
            while ($cursor->lte($limit)) {
                $dateKey = $cursor->toDateString();
                foreach ($roomIds as $rid) {
                    $grid[(int) $rid][$dateKey][] = [
                        'type' => $adv->is_consumed ? 'consumed_advance' : 'active_advance',
                        'ref' => $adv->receipt_number ?: 'ADV-' . $adv->id,
                        'customer_name' => $adv->customer_name,
                        'source' => $adv->source,
                        'advance_id' => $adv->id,
                        'invoice_id' => $adv->invoice_id,
                    ];
                }
                $cursor->addDay();
            }
        }

        $invoices = Invoice::with(['client:id,name', 'items:id,invoice_id,room_id'])
            ->whereNotNull('check_in_date')
            ->when($consumedInvoiceIds !== [], fn ($q) => $q->whereNotIn('id', $consumedInvoiceIds))
            ->whereDate('check_in_date', '<=', $end->toDateString())
            ->where(function ($q) use ($start) {
                $q->where(fn ($i) => $i->whereNotNull('check_out_date')->whereDate('check_out_date', '>', $start->toDateString()))
                    ->orWhere(fn ($i) => $i->whereNull('check_out_date')->whereDate('check_in_date', '>=', $start->toDateString()));
            })
            ->get();

        foreach ($invoices as $inv) {
            $checkIn = Carbon::parse($inv->check_in_date)->startOfDay();
            $lastNight = $inv->check_out_date && Carbon::parse($inv->check_out_date)->gt($checkIn)
                ? Carbon::parse($inv->check_out_date)->subDay()->startOfDay()
                : $checkIn->copy();

            $cursor = $checkIn->copy()->max($start);
            $limit = $lastNight->copy()->min($end);
            while ($cursor->lte($limit)) {
                $dateKey = $cursor->toDateString();
                foreach ($inv->items->pluck('room_id')->unique() as $rid) {
                    $grid[(int) $rid][$dateKey][] = [
                        'type' => 'invoiced',
                        'ref' => $inv->invoice_number,
                        'customer_name' => $inv->client_display_name,
                        'source' => $inv->source,
                        'invoice_id' => $inv->id,
                    ];
                }
                $cursor->addDay();
            }
        }

        $overlaps = [];
        $roomPayload = $rooms->map(function (Room $room) use ($grid, &$overlaps): array {
            $dates = $grid[$room->id] ?? [];
            ksort($dates);
            foreach ($dates as $d => $entries) {
                if (count($entries) > 1) {
                    $overlaps[] = [
                        'room_number' => $room->room_number,
                        'date' => $d,
                        'entries' => $entries,
                    ];
                }
            }

            return [
                'room_id' => $room->id,
                'room_number' => $room->room_number,
                'room_type' => $room->room_type,
                'booked_dates' => $dates,
            ];
        })->values()->all();

        return $this->jsonResponse([
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'room_count' => count($roomPayload),
            'overlap_count' => count($overlaps),
            'overlaps' => $overlaps,
            'rooms' => $roomPayload,
        ]);
    }
}
