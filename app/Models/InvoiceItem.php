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
}
