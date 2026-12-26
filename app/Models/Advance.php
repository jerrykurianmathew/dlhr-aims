<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Advance extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function rooms()
    {
        return $this->belongsToMany(Room::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function gstRate()
    {
        return $this->belongsTo(GstRate::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(Account::class, 'payment_method_id');
    }

    public function isCancelled(): bool
    {
        return ($this->status ?? 'active') === 'cancelled';
    }

    public function roomNumbersLabel(): string
    {
        $numbers = $this->rooms->pluck('room_number')->filter()->implode(', ');

        return $numbers !== '' ? $numbers : ($this->room?->room_number ?? 'N/A');
    }

    public function whatsappPhone(): ?string
    {
        $raw = trim((string) ($this->guest_phone ?? ''));
        if ($raw === '') {
            $raw = trim((string) ($this->client?->phone ?? ''));
        }
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        return $digits;
    }
}
