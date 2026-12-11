<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'role',
        'village', 'district', 'business_name', 'is_verified', 'is_active', 'language',
        'vehicle_type', 'vehicle_registration',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_verified' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function listings()
    {
        return $this->hasMany(CropListing::class, 'farmer_id');
    }

    public function offers()
    {
        return $this->hasMany(Offer::class, 'buyer_id');
    }

    public function deliveryLocations()
    {
        return $this->hasMany(DeliveryLocation::class, 'delivery_partner_id');
    }

    public function deliveryTransactions()
    {
        return $this->hasMany(Transaction::class, 'delivery_partner_id');
    }

    public function managedDeliveryDrivers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'dealer_delivery_drivers', 'dealer_id', 'driver_id')
            ->withTimestamps();
    }

    public function driverDealers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'dealer_delivery_drivers', 'driver_id', 'dealer_id')
            ->withTimestamps();
    }

    public function adminActivityLogs()
    {
        return $this->hasMany(AdminActivityLog::class, 'actor_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }
}