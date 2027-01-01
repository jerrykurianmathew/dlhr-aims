<?php

namespace App\Http\Controllers;

use App\Models\Advance;
use App\Models\Invoice;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BookingCalendarController extends Controller
{
    public function index(Request $request)
    {
        $startInput = $request->query('start');
        $start = $startInput ? Carbon::parse($startInput)->startOfDay() : Carbon::today()->startOfDay();
        $daysCount = (int) $request->query('days', 14);
        if (!in_array($daysCount, [7, 14, 30], true)) {
            $daysCount = 14;
        }
        $end = $start->copy()->addDays($daysCount - 1);

        $dates = [];
        for ($i = 0; $i < $daysCount; $i++) {
            $dates[] = $start->copy()->addDays($i);
        }

        $rooms = Room::orderBy('room_number')->get();

        // Map [room_id][Y-m-d] => list of booking badges
        $grid = [];

        $advances = Advance::with(['rooms:id', 'room:id'])
            ->whereNotNull('booking_date')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->whereDate('booking_date', '<=', $end->toDateString())
            ->where(function ($q) use ($start) {
                $q->where(function ($inner) use ($start) {
                    $inner->whereNotNull('check_out_date')
                        ->whereDate('check_out_date', '>', $start->toDateString());
                })->orWhere(function ($inner) use ($start) {
                    $inner->whereNull('check_out_date')
                        ->whereDate('booking_date', '>=', $start->toDateString());
                });
            })
            ->get();

        $consumedInvoiceIds = $advances->pluck('invoice_id')->filter()->unique()->all();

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
                        'type' => $adv->is_consumed ? 'consumed' : 'active',
                        'label' => $adv->customer_name,
                        'ref' => $adv->receipt_number ?: 'ADV-' . $adv->id,
                        'url' => $adv->invoice_id ? route('invoices.show', $adv->invoice_id) : route('advances.edit', $adv),
                        'convert_url' => !$adv->is_consumed ? route('invoices.create', ['advance_id' => $adv->id]) : null,
                    ];
                }
                $cursor->addDay();
            }
        }

        // Also overlay invoices with check_in_date not already shown via a linked advance
        $invoices = Invoice::with(['client:id,name', 'items:id,invoice_id,room_id,item_type'])
            ->active()
            ->whereNotNull('check_in_date')
            ->when($consumedInvoiceIds !== [], fn ($q) => $q->whereNotIn('id', $consumedInvoiceIds))
            ->whereDate('check_in_date', '<=', $end->toDateString())
            ->where(function ($q) use ($start) {
                $q->where(function ($inner) use ($start) {
                    $inner->whereNotNull('check_out_date')
                        ->whereDate('check_out_date', '>', $start->toDateString());
                })->orWhere(function ($inner) use ($start) {
                    $inner->whereNull('check_out_date')
                        ->whereDate('check_in_date', '>=', $start->toDateString());
                });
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
                foreach ($inv->items->pluck('room_id')->filter()->unique() as $rid) {
                    $grid[(int) $rid][$dateKey][] = [
                        'type' => 'invoiced',
                        'label' => $inv->client_display_name,
                        'ref' => $inv->invoice_number,
                        'url' => route('invoices.show', $inv),
                        'convert_url' => null,
                    ];
                }
                $cursor->addDay();
            }
        }

        $prevStart = $start->copy()->subDays($daysCount)->toDateString();
        $nextStart = $start->copy()->addDays($daysCount)->toDateString();

        return view('bookings.calendar', compact('rooms', 'dates', 'grid', 'start', 'end', 'daysCount', 'prevStart', 'nextStart'));
    }
}
