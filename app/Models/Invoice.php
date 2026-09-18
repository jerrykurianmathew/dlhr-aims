<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $guarded = [];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function advances()
    {
        return $this->hasMany(Advance::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }
}
