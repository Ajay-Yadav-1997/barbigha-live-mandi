<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = [
        'crop_listing_id', 'buyer_id', 'price_per_quintal',
        'transport_cost', 'loading_cost', 'other_cost',
        'net_amount', 'message', 'status', 'expires_at',
        'pending_recipient_id',
    ];

    protected $casts = [
        'price_per_quintal' => 'decimal:2',
        'transport_cost'    => 'decimal:2',
        'loading_cost'      => 'decimal:2',
        'other_cost'        => 'decimal:2',
        'net_amount'        => 'decimal:2',
        'expires_at'        => 'datetime',
        'pending_recipient_id' => 'integer',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class, 'crop_listing_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function pendingRecipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pending_recipient_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(OfferRevision::class)->orderBy('revision_number');
    }

    public static function calculateNet(float $qty, float $price, float $transport = 0, float $loading = 0, float $other = 0): float
    {
        return round(($qty * $price) - $transport - $loading - $other, 2);
    }
}