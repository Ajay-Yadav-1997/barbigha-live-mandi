<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\DeliveryTrackingController;
use App\Http\Controllers\DealerDriverController;
use App\Http\Controllers\MarketplaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MarketplaceController::class, 'home'])->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::get('/market', [MarketplaceController::class, 'browse'])->name('market');
Route::get('/listings/{listing}', [MarketplaceController::class, 'showListing'])
    ->whereNumber('listing')
    ->name('listings.show');

Route::middleware('auth')->post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'active.account'])->group(function () {
    Route::get('/dashboard', [MarketplaceController::class, 'dashboard'])->name('dashboard');
    Route::get('/driver-roster', [DealerDriverController::class, 'index'])->name('driver-roster.index');
    Route::post('/driver-roster', [DealerDriverController::class, 'store'])->name('driver-roster.store');
    Route::delete('/driver-roster/{driver}', [DealerDriverController::class, 'destroy'])
        ->whereNumber('driver')
        ->name('driver-roster.destroy');
    Route::get('/listings/create', [MarketplaceController::class, 'createListing'])->name('listings.create');
    Route::post('/listings', [MarketplaceController::class, 'storeListing'])->name('listings.store');
    Route::post('/listings/{listing}/cancel', [MarketplaceController::class, 'cancelListing'])->name('listings.cancel');
    Route::post('/listings/{listing}/offers', [MarketplaceController::class, 'storeOffer'])->name('offers.store');
    Route::post('/offers/{offer}/accept', [MarketplaceController::class, 'acceptOffer'])->name('offers.accept');
    Route::post('/offers/{offer}/reject', [MarketplaceController::class, 'rejectOffer'])->name('offers.reject');
    Route::get('/transactions/{transaction}/delivery', [MarketplaceController::class, 'showDelivery'])
        ->whereNumber('transaction')
        ->name('transactions.delivery');
    Route::get('/transactions/{transaction}/tracking', [DeliveryTrackingController::class, 'show'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.tracking');
    Route::post('/transactions/{transaction}/tracking/start', [DeliveryTrackingController::class, 'start'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.tracking.start');
    Route::post('/transactions/{transaction}/tracking/location', [DeliveryTrackingController::class, 'updateLocation'])
        ->whereNumber('transaction')
        ->middleware('throttle:12,1')
        ->name('transactions.delivery.tracking.location');
    Route::post('/transactions/{transaction}/tracking/stop', [DeliveryTrackingController::class, 'stop'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.tracking.stop');
    Route::post('/transactions/{transaction}/delivery/quote', [MarketplaceController::class, 'storeDeliveryQuote'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.quote');
    Route::post('/transactions/{transaction}/delivery/accept', [MarketplaceController::class, 'acceptDeliveryQuote'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.accept');
    Route::post('/transactions/{transaction}/delivery/pickup', [MarketplaceController::class, 'confirmDeliveryPickup'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.pickup');
    Route::post('/transactions/{transaction}/delivery/complete', [MarketplaceController::class, 'confirmDelivery'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.complete');
    Route::post('/transactions/{transaction}/delivery/payment', [MarketplaceController::class, 'recordDeliveryPayment'])
        ->whereNumber('transaction')
        ->name('transactions.delivery.payment');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active.account', 'admin'])
    ->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users.index');
        Route::patch('/users/{user}/status', [AdminController::class, 'updateUserStatus'])
            ->whereNumber('user')
            ->name('users.status');
        Route::get('/delivery-partners', [AdminController::class, 'deliveryPartners'])->name('delivery-partners.index');
        Route::post('/delivery-partners/{partner}/verify', [AdminController::class, 'verifyDeliveryPartner'])
            ->whereNumber('partner')
            ->name('delivery-partners.verify');
        Route::get('/listings', [AdminController::class, 'listings'])->name('listings.index');
        Route::patch('/listings/{listing}/visibility', [AdminController::class, 'updateListingVisibility'])
            ->whereNumber('listing')
            ->name('listings.visibility');
        Route::get('/offers', [AdminController::class, 'offers'])->name('offers.index');
        Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions.index');
        Route::get('/activity', [AdminController::class, 'activity'])->name('activity.index');
    });
