<?php

use Illuminate\Foundation\Inspiring;
use App\Models\DeliveryLocation;
use App\Services\OfferExpiryService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    DeliveryLocation::query()->where('recorded_at', '<', now()->subDays(30))->delete();
})->daily()->name('prune-delivery-locations');

Schedule::call(function (): void {
    app(OfferExpiryService::class)->expireDue();
})->everyMinute()->name('expire-pending-offers');

Schedule::call(function (): void {
    app(SubscriptionService::class)->expireDue();
})->everyMinute()->name('expire-subscriptions');
