<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    protected $guarded = [];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function gstRate()
    {
        return $this->belongsTo(GstRate::class);
    }

    public function isAddon(): bool
    {
        return ($this->item_type ?? 'room') === 'addon' || $this->room_id === null;
    }

    public function displayTitle(): string
    {
        if ($this->isAddon()) {
            return $this->description ?: 'Additional Charge';
        }

        return 'Room ' . ($this->room?->room_number ?? 'N/A');
    }

    public function displaySubtitle(): string
    {
        if ($this->isAddon()) {
            return 'SAC ' . ($this->sac_code ?: '996311');
        }

        return $this->room?->room_type ?? 'General';
    }
}
