<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManualPaymentRequest extends Model
{
    protected $table = 'payment_requests';

    protected $fillable = [
        'reference',
        'user_id',
        'commission_id',
        'subscription_id',
        'purpose',
        'amount',
        'upi_id_snapshot',
        'qr_image_path_snapshot',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'subscription_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ManualPaymentTransaction::class, 'payment_request_id')->latest();
    }
}
