<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferRevision extends Model
{
    protected $fillable = [
        'revision_number',
        'proposer_id',
        'recipient_id',
        'price_per_quintal',
        'transport_cost',
        'loading_cost',
        'other_cost',
        'net_amount',
        'message',
        'status',
        'responded_at',
    ];

    protected $casts = [
        'revision_number' => 'integer',
        'proposer_id' => 'integer',
        'recipient_id' => 'integer',
        'price_per_quintal' => 'decimal:2',
        'transport_cost' => 'decimal:2',
        'loading_cost' => 'decimal:2',
        'other_cost' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'responded_at' => 'datetime',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposer_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
