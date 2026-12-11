<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefundCase extends Model
{
    protected $fillable = [
        'commission_id',
        'opened_by_user_id',
        'reason',
        'status',
        'closed_by_user_id',
        'closed_at',
        'closed_reason',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
    ];

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->latest('refunded_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RefundEvent::class)->latest();
    }
}
