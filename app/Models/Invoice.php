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
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
    }

    public function advances()
    {
        return $this->hasMany(Advance::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function getClientDisplayNameAttribute()
    {
        return $this->client?->name ?? $this->client_name ?? 'N/A';
    }

    public function isCancelled(): bool
    {
        return ($this->status ?? 'active') === 'cancelled';
    }

    public function scopeActive($query)
    {
        return $query->where(fn ($q) => $q->whereNull('invoices.status')->orWhere('invoices.status', '!=', 'cancelled'));
    }

    public function whatsappPhone(): ?string
    {
        $raw = trim((string) ($this->client?->phone ?? ''));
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
