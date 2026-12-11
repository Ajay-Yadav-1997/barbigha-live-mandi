<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Commission extends Model
{
    protected $fillable = [
        'commission_rule_id',
        'payer_user_id',
        'rule_name',
        'payer_role',
        'commission_type',
        'rate_snapshot',
        'calculation_base',
        'base_amount',
        'commission_amount',
        'payment_status',
        'calculated_at',
    ];

    protected $casts = [
        'rate_snapshot' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'calculated_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class, 'commission_rule_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    public function paymentRequest(): HasOne
    {
        return $this->hasOne(ManualPaymentRequest::class);
    }

    public function refundCase(): HasOne
    {
        return $this->hasOne(RefundCase::class);
    }
}
