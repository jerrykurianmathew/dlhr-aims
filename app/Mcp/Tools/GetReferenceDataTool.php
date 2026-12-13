<?php

namespace App\Mcp\Tools;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Room;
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
class GetReferenceDataTool extends AimsTool
{
    protected string $name = 'get_reference_data';

    protected string $title = 'Get Reference Data';

    protected string $description = 'List all rooms (with base rates), GST rates, payment accounts, expense categories, unconsumed advances, and clients in a single call.';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        $categoriesQuery = ExpenseCategory::query()->orderBy('name');
        if (!$user->canViewDrawings()) {
            $categoriesQuery->where('is_operational', true);
        }

        return $this->jsonResponse([
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->normalizedRole(),
                'can_write_operations' => $user->canWriteOperations(),
                'can_view_reports' => $user->canViewReports(),
                'can_view_drawings' => $user->canViewDrawings(),
            ],
            'rooms' => Room::orderBy('room_number')->get(['id', 'room_number', 'room_type', 'base_rate', 'status'])
                ->map(fn (Room $room) => [
                    'id' => $room->id,
                    'room_number' => $room->room_number,
                    'room_type' => $room->room_type,
                    'base_rate' => round((float) $room->base_rate, 2),
                    'status' => $room->status,
                ])->values()->all(),
            'gst_rates' => GstRate::orderBy('rate_percentage')->get(['id', 'name', 'rate_percentage'])
                ->map(fn (GstRate $rate) => [
                    'id' => $rate->id,
                    'name' => $rate->name,
                    'rate_percentage' => (float) $rate->rate_percentage,
                ])->values()->all(),
            'accounts' => Account::orderBy('name')->get(['id', 'name', 'type'])
                ->map(fn (Account $account) => [
                    'id' => $account->id,
                    'name' => $account->name,
                    'type' => $account->type,
                ])->values()->all(),
            'expense_categories' => $categoriesQuery->get(['id', 'name', 'is_operational'])
                ->map(fn (ExpenseCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'is_operational' => (bool) $category->is_operational,
                ])->values()->all(),
            'unconsumed_advances' => Advance::with(['rooms:id,room_number', 'paymentMethod:id,name'])
                ->where('is_consumed', false)
                ->orderBy('date', 'desc')
                ->get()
                ->map(fn (Advance $adv) => [
                    'id' => $adv->id,
                    'customer_name' => $adv->customer_name,
                    'amount' => round((float) $adv->amount, 2),
                    'date' => $adv->date,
                    'booking_date' => $adv->booking_date,
                    'payment_method' => $adv->paymentMethod?->name,
                    'room_ids' => $adv->rooms->pluck('id')->values()->all(),
                    'room_numbers' => $adv->rooms->pluck('room_number')->values()->all(),
                ])->values()->all(),
            'total_clients' => Client::count(),
            'clients' => Client::orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'company_name', 'phone', 'gst_number'])
                ->map(fn (Client $client) => [
                    'id' => $client->id,
                    'name' => $client->name,
                    'company_name' => $client->company_name,
                    'phone' => $client->phone,
                    'gst_number' => $client->gst_number,
                ])->values()->all(),
        ]);
    }
}
