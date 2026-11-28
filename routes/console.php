<?php

use Illuminate\Foundation\Inspiring;
use App\Models\DeliveryLocation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    DeliveryLocation::query()->where('recorded_at', '<', now()->subDays(30))->delete();
})->daily()->name('prune-delivery-locations');
