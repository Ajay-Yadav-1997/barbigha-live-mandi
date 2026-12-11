<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Transaction extends Model
{
    protected $fillable = [
        'crop_listing_id', 'offer_id', 'offer_revision_id', 'accepted_by_user_id', 'farmer_id', 'buyer_id',
        'agreed_price_per_quintal', 'agreed_quantity', 'actual_quantity',
        'transport_cost', 'loading_cost', 'other_deductions', 'final_amount',
        'status', 'weight_receipt_path', 'quality_notes', 'pickup_at', 'payment_at',
        'delivery_status', 'delivery_partner_name', 'delivery_partner_phone',
        'delivery_vehicle', 'delivery_destination', 'delivery_distance_km', 'delivery_rate_per_km',
        'delivery_handling_fee', 'delivery_toll_fee', 'delivery_fee',
        'delivery_proof_path', 'delivery_payment_method',
        'delivery_payment_reference', 'delivery_quoted_at',
        'delivery_picked_up_at', 'delivery_delivered_at', 'delivery_paid_at',
        'delivery_partner_id', 'delivery_tracking_consent_at',
        'delivery_tracking_started_at', 'delivery_tracking_stopped_at',
        'cancellation_reason', 'cancelled_by_user_id', 'cancelled_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction): void {
            $transaction->deal_code ??= 'BLM-'.Str::upper((string) Str::ulid());
        });

        static::created(function (Transaction $transaction): void {
            $transaction->events()->create([
                'actor_user_id' => $transaction->accepted_by_user_id ?? $transaction->farmer_id,
                'event_type' => 'deal_created',
                'status_type' => 'deal',
                'to_status' => $transaction->status,
            ]);
            $transaction->events()->create([
                'actor_user_id' => $transaction->accepted_by_user_id ?? $transaction->farmer_id,
                'event_type' => 'deal_confirmed',
                'status_type' => 'deal',
                'from_status' => 'created',
                'to_status' => 'confirmed',
            ]);
        });
    }

    protected $casts = [
        'offer_revision_id' => 'integer',
        'accepted_by_user_id' => 'integer',
        'agreed_price_per_quintal' => 'decimal:2',
        'agreed_quantity'          => 'decimal:2',
        'actual_quantity'          => 'decimal:2',
        'transport_cost'           => 'decimal:2',
        'loading_cost'             => 'decimal:2',
        'other_deductions'         => 'decimal:2',
        'final_amount'             => 'decimal:2',
        'delivery_distance_km'     => 'decimal:2',
        'delivery_rate_per_km'      => 'decimal:2',
        'delivery_handling_fee'     => 'decimal:2',
        'delivery_toll_fee'         => 'decimal:2',
        'delivery_fee'              => 'decimal:2',
        'pickup_at'                => 'datetime',
        'payment_at'               => 'datetime',
        'delivery_quoted_at'       => 'datetime',
        'delivery_picked_up_at'    => 'datetime',
        'delivery_delivered_at'    => 'datetime',
        'delivery_paid_at'         => 'datetime',
        'delivery_tracking_consent_at' => 'datetime',
        'delivery_tracking_started_at' => 'datetime',
        'delivery_tracking_stopped_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class, 'crop_listing_id');
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function offerRevision(): BelongsTo
    {
        return $this->belongsTo(OfferRevision::class);
    }

    public function commission(): HasOne
    {
        return $this->hasOne(Commission::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function deliveryPartner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_partner_id');
    }

    public function deliveryLocations(): HasMany
    {
        return $this->hasMany(DeliveryLocation::class)->orderBy('recorded_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DealEvent::class)->orderBy('created_at')->orderBy('id');
    }
}
