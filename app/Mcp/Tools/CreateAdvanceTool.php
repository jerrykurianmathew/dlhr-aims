<?php

namespace App\Mcp\Tools;

use App\Models\EventLog;
use App\Services\AdvanceService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsDestructive(false)]
#[IsOpenWorld(false)]
class CreateAdvanceTool extends AimsTool
{
    protected string $name = 'create_advance';

    protected string $title = 'Create Advance';

    protected string $description = 'Record a booking advance payment linked to one or more rooms so it can later be applied to an invoice.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_name' => $schema->string()->max(255)->description('Guest or customer name paying the advance (optional if client_id is provided).'),
            'client_id' => $schema->integer()->min(1)->description('Optional registered Client ID (use for B2B GST bookings so the advance matches the checkout invoice contact in Zoho Books).'),
            'amount' => $schema->number()->min(0.01)->description('Total advance amount received in INR, inclusive of GST (minimum 0.01).')->required(),
            'gst_rate_id' => $schema->integer()->min(1)->description('Optional GST rate ID applied to the receipt voucher (or use gst_percentage).'),
            'gst_percentage' => $schema->number()->min(0)->max(100)->description('Optional GST percentage applied to the receipt voucher, e.g. 5 or 12 (used when gst_rate_id is omitted).'),
            'room_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->min(1)
                ->description('Array of room IDs associated with this booking (provide either room_ids or room_numbers).'),
            'room_numbers' => $schema->array()
                ->items($schema->string()->max(50))
                ->min(1)
                ->description('Array of room numbers such as ["101", "102"] (provide either room_numbers or room_ids).'),
            'date' => $schema->string()->description('Date advance was received in YYYY-MM-DD format (defaults to today).'),
            'booking_date' => $schema->string()->description('Optional check-in / booking date in YYYY-MM-DD format.'),
            'check_out_date' => $schema->string()->description('Optional check-out date in YYYY-MM-DD format (used by the Room Availability Calendar).'),
            'guest_phone' => $schema->string()->max(30)->description('Optional guest phone number for WhatsApp sharing.'),
            'source' => $schema->string()->max(40)->description('Optional booking source/channel (e.g. Direct, Walk-in, Booking.com, MakeMyTrip, Agoda, Goibibo, Agent / Driver, Other).'),
            'notes' => $schema->string()->max(1000)->description('Optional booking notes or reference.'),
            'payment_method_id' => $schema->integer()->min(1)->description('Optional account ID (or use payment_method).'),
            'payment_method' => $schema->string()->max(255)->description('Optional payment account name such as "Cash", "UPI", or "Bank".'),
        ];
    }

    public function handle(Request $request, AdvanceService $advanceService): Response
    {
        $user = $this->requireWritableUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (empty($request->get('date'))) {
            $request->merge(['date' => date('Y-m-d')]);
        }

        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255', 'required_without:client_id'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'gst_rate_id' => ['nullable', 'integer', 'exists:gst_rates,id'],
            'gst_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'room_ids' => ['nullable', 'array', 'min:1', 'required_without:room_numbers'],
            'room_ids.*' => ['integer', 'exists:rooms,id'],
            'room_numbers' => ['nullable', 'array', 'min:1', 'required_without:room_ids'],
            'room_numbers.*' => ['string', 'max:50'],
            'date' => ['required', 'date_format:Y-m-d'],
            'booking_date' => ['nullable', 'date_format:Y-m-d'],
            'check_out_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:booking_date'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'source' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $resolvedRoomIds = array_map('intval', $validated['room_ids'] ?? []);
            foreach ($validated['room_numbers'] ?? [] as $roomNumber) {
                $resolvedRoomIds[] = $this->resolveRoom(null, $roomNumber)->id;
            }
            $validated['room_ids'] = array_values(array_unique($resolvedRoomIds));

            $validated['payment_method_id'] = $this->resolveAccountId(
                isset($validated['payment_method_id']) ? (int) $validated['payment_method_id'] : null,
                $validated['payment_method'] ?? null,
            );

            if (!empty($validated['gst_rate_id']) || isset($validated['gst_percentage'])) {
                $validated['gst_rate_id'] = $this->resolveGstRate(
                    isset($validated['gst_rate_id']) ? (int) $validated['gst_rate_id'] : null,
                    isset($validated['gst_percentage']) ? (float) $validated['gst_percentage'] : null,
                )->id;
            }
        } catch (InvalidArgumentException $e) {
            EventLog::record('mcp', 'error', 'mcp.create_advance', $e->getMessage(), 'advance', null, null, null, $user->id);

            return Response::error($e->getMessage());
        }

        $advance = $advanceService->createAdvance($validated);

        EventLog::record(
            'mcp',
            'success',
            'mcp.create_advance',
            "Recorded Advance #{$advance->id} of ₹" . number_format((float) $advance->amount, 2) . " for {$advance->customer_name} via MCP.",
            'advance',
            $advance->id,
            "Advance #{$advance->id} ({$advance->customer_name})",
            ['amount' => round((float) $advance->amount, 2)],
            $user->id
        );

        return $this->jsonResponse([
            'message' => "Advance #{$advance->id} of ₹" . number_format((float) $advance->amount, 2) . " recorded for {$advance->customer_name}.",
            'advance' => [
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
            ],
        ]);
    }
}
