<?php

use App\Http\Controllers\Api\ListingController;
use App\Http\Controllers\Api\DeliveryTrackingController;
use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\RateController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/rates/bihar', [RateController::class, 'bihar']);
Route::get('/rates/bihar/average', [RateController::class, 'average']);
Route::get('/rates/bihar/reference', [RateController::class, 'reference']);

Route::get('/listings', [ListingController::class, 'index']);

Route::middleware(['auth:sanctum', 'active.account'])->group(function () {
    Route::post('/listings', [ListingController::class, 'store']);
    Route::get('/listings/my', [ListingController::class, 'myListings']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);
    Route::post('/offers', [OfferController::class, 'store']);
    Route::post('/offers/{offer}/counter', [OfferController::class, 'counter']);
    Route::post('/offers/{offer}/accept', [OfferController::class, 'accept']);
    Route::post('/offers/{offer}/reject', [OfferController::class, 'reject']);
    Route::post('/transactions/{transaction}/cancel', [TransactionController::class, 'cancel'])
        ->whereNumber('transaction');
});

Route::post('/mobile/delivery/login', [MobileAuthController::class, 'deliveryLogin'])->middleware('throttle:10,1');
Route::post('/mobile/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'active.account', 'abilities:delivery:track', 'throttle:120,1'])->group(function () {
    Route::post('/mobile/delivery/logout', [MobileAuthController::class, 'logout']);
    Route::get('/deliveries/assigned', [DeliveryTrackingController::class, 'assigned']);
    Route::post('/deliveries/{transaction}/tracking/start', [DeliveryTrackingController::class, 'start'])
        ->whereNumber('transaction');
    Route::post('/deliveries/{transaction}/tracking/location', [DeliveryTrackingController::class, 'updateLocation'])
        ->whereNumber('transaction')
        ->middleware('throttle:12,1');
    Route::post('/deliveries/{transaction}/tracking/stop', [DeliveryTrackingController::class, 'stop'])
        ->whereNumber('transaction');
    Route::get('/deliveries/{transaction}/tracking', [DeliveryTrackingController::class, 'show'])
        ->whereNumber('transaction');
});