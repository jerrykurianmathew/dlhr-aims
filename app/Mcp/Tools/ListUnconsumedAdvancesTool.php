<?php

namespace App\Mcp\Tools;

use App\Models\Advance;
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
class ListUnconsumedAdvancesTool extends AimsTool
{
    protected string $name = 'list_unconsumed_advances';

    protected string $title = 'List Unconsumed Advances';

    protected string $description = 'List unconsumed advance payments, optionally filtered by room_ids and invoice_date (matching the invoice builder applicability rules).';

    public function schema(JsonSchema $schema): array
    {
        return [
            'room_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->description('Optional room IDs to filter advances linked to at least one of these rooms.'),
            'invoice_date' => $schema->string()->description('Optional invoice date (YYYY-MM-DD). If provided, advances with a booking_date after this date are excluded.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $validated = $request->validate([
            'room_ids' => ['nullable', 'array'],
            'room_ids.*' => ['integer', 'min:1'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $roomIds = array_map('intval', $validated['room_ids'] ?? []);
        $invoiceDate = $validated['invoice_date'] ?? null;

        $query = Advance::with(['rooms:id,room_number,room_type', 'paymentMethod:id,name'])
            ->where('is_consumed', false)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->orderBy('date', 'desc');

        if ($roomIds !== []) {
            $query->whereHas('rooms', fn ($q) => $q->whereIn('rooms.id', $roomIds));
        }

        if ($invoiceDate !== null) {
            $query->where(function ($q) use ($invoiceDate) {
                $q->whereNull('booking_date')
                    ->orWhere('booking_date', '<=', $invoiceDate);
            });
        }

        $advances = $query->get();

        return $this->jsonResponse([
            'count' => $advances->count(),
            'advances' => $advances->map(fn (Advance $adv) => [
                'id' => $adv->id,
                'receipt_number' => $adv->receipt_number,
                'client_id' => $adv->client_id,
                'customer_name' => $adv->customer_name,
                'amount' => round((float) $adv->amount, 2),
                'gst_rate_id' => $adv->gst_rate_id,
                'taxable_amount' => $adv->taxable_amount !== null ? round((float) $adv->taxable_amount, 2) : null,
                'gst_amount' => $adv->gst_amount !== null ? round((float) $adv->gst_amount, 2) : null,
                'date' => $adv->date,
                'booking_date' => $adv->booking_date,
                'check_out_date' => $adv->check_out_date,
                'guest_phone' => $adv->guest_phone,
                'notes' => $adv->notes,
                'status' => $adv->status ?? 'active',
                'payment_method_id' => $adv->payment_method_id,
                'payment_method' => $adv->paymentMethod?->name,
                'zoho_payment_id' => $adv->zoho_payment_id,
                'rooms' => $adv->rooms->map(fn ($r) => [
                    'id' => $r->id,
                    'room_number' => $r->room_number,
                    'room_type' => $r->room_type,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }
}
