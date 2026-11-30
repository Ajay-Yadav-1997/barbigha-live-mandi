<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class CropListing extends Model
{
    protected $appends = ['photo_url'];

    protected $fillable = [
        'farmer_id', 'crop_name', 'crop_type', 'quantity_quintal',
        'village', 'district', 'photo_path', 'expected_price',
        'reference_price_per_quintal', 'floor_price_per_quintal',
        'mandi_market', 'quality_grade',
        'status', 'notes', 'created_by_agent', 'agent_id',
        'is_hidden', 'moderation_note', 'moderated_by', 'moderated_at',
    ];

    protected $casts = [
        'quantity_quintal' => 'decimal:2',
        'expected_price'   => 'decimal:2',
        'reference_price_per_quintal' => 'decimal:2',
        'floor_price_per_quintal' => 'decimal:2',
        'created_by_agent' => 'boolean',
        'is_hidden' => 'boolean',
        'moderated_at' => 'datetime',
    ];

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function pendingOffers(): HasMany
    {
        return $this->hasMany(Offer::class)->where('status', 'pending')->orderByDesc('net_amount');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(Transaction::class);
    }

    public function bestOffer()
    {
        return $this->pendingOffers()->first();
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? Storage::disk(config('filesystems.upload_disk'))->url($this->photo_path)
            : null;
    }
}