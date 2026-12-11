<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UserSubscription extends Model
{
    protected $fillable = [
        'user_id',
        'subscription_plan_id',
        'renewed_from_subscription_id',
        'plan_name_snapshot',
        'price_paid',
        'duration_days',
        'features_snapshot',
        'listing_limit_snapshot',
        'offer_limit_snapshot',
        'status',
        'starts_at',
        'expires_at',
        'activated_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'subscription_plan_id' => 'integer',
        'renewed_from_subscription_id' => 'integer',
        'price_paid' => 'decimal:2',
        'duration_days' => 'integer',
        'features_snapshot' => 'array',
        'listing_limit_snapshot' => 'integer',
        'offer_limit_snapshot' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'activated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_subscription_id');
    }

    public function paymentRequest(): HasOne
    {
        return $this->hasOne(ManualPaymentRequest::class, 'subscription_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
