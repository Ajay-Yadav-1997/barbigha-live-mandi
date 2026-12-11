<?php

use App\Http\Controllers\AdminCommissionController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPaymentController;
use App\Http\Controllers\AdminRefundController;
use App\Http\Controllers\AdminRevenueReportController;
use App\Http\Controllers\AdminSubscriptionController;
use App\Http\Controllers\Api\DeliveryTrackingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DealerDriverController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ManualPaymentController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\SubscriptionController;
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
    Route::get('/documents/{invoice}', [DocumentController::class, 'show'])
        ->whereNumber('invoice')
        ->name('documents.show');
    Route::get('/documents/{invoice}/download', [DocumentController::class, 'download'])
        ->whereNumber('invoice')
        ->name('documents.download');
    Route::get('/driver-roster', [DealerDriverController::class, 'index'])->name('driver-roster.index');
    Route::post('/driver-roster', [DealerDriverController::class, 'store'])->name('driver-roster.store');
    Route::delete('/driver-roster/{driver}', [DealerDriverController::class, 'destroy'])
        ->whereNumber('driver')
        ->name('driver-roster.destroy');
    Route::get('/listings/create', [MarketplaceController::class, 'createListing'])->name('listings.create');
    Route::post('/listings', [MarketplaceController::class, 'storeListing'])->name('listings.store');
    Route::post('/listings/{listing}/cancel', [MarketplaceController::class, 'cancelListing'])->name('listings.cancel');
    Route::post('/listings/{listing}/offers', [MarketplaceController::class, 'storeOffer'])->name('offers.store');
    Route::post('/offers/{offer}/counter', [MarketplaceController::class, 'counterOffer'])->name('offers.counter');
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
    Route::post('/transactions/{transaction}/cancel', [MarketplaceController::class, 'cancelDeal'])
        ->whereNumber('transaction')
        ->name('transactions.cancel');
    Route::get('/payments/commissions/{commission}', [ManualPaymentController::class, 'showCommission'])
        ->whereNumber('commission')
        ->name('payments.commissions.show');
    Route::post('/payments/commissions/{commission}', [ManualPaymentController::class, 'createCommissionRequest'])
        ->whereNumber('commission')
        ->name('payments.commissions.request');
    Route::post('/payments/requests/{paymentRequest}/transactions', [ManualPaymentController::class, 'submitTransaction'])
        ->whereNumber('paymentRequest')
        ->middleware('throttle:10,1')
        ->name('payments.requests.transactions.store');
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::post('/subscriptions/{plan}/purchase', [SubscriptionController::class, 'purchase'])
        ->whereNumber('plan')
        ->name('subscriptions.purchase');
    Route::get('/payments/subscriptions/{subscription}', [ManualPaymentController::class, 'showSubscription'])
        ->whereNumber('subscription')
        ->name('payments.subscriptions.show');
    Route::post('/payments/subscriptions/{subscription}/transactions', [ManualPaymentController::class, 'submitSubscriptionTransaction'])
        ->whereNumber('subscription')
        ->middleware('throttle:10,1')
        ->name('payments.subscriptions.transactions.store');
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
        Route::get('/reports/revenue', [AdminRevenueReportController::class, 'index'])->name('reports.revenue');
        Route::get('/commissions', [AdminCommissionController::class, 'index'])->name('commissions.index');
        Route::post('/commissions/rules', [AdminCommissionController::class, 'storeRule'])->name('commissions.rules.store');
        Route::patch('/commissions/rules/{commissionRule}/status', [AdminCommissionController::class, 'updateRuleStatus'])
            ->whereNumber('commissionRule')
            ->name('commissions.rules.status');
        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
        Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
        Route::post('/refunds/{refundCase}/record', [AdminRefundController::class, 'record'])
            ->whereNumber('refundCase')
            ->name('refunds.record');
        Route::post('/refunds/{refundCase}/close', [AdminRefundController::class, 'close'])
            ->whereNumber('refundCase')
            ->name('refunds.close');
        Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/plans', [AdminSubscriptionController::class, 'storePlan'])->name('subscriptions.plans.store');
        Route::patch('/subscriptions/plans/{plan}', [AdminSubscriptionController::class, 'updatePlan'])
            ->whereNumber('plan')
            ->name('subscriptions.plans.update');
        Route::patch('/subscriptions/plans/{plan}/status', [AdminSubscriptionController::class, 'updatePlanStatus'])
            ->whereNumber('plan')
            ->name('subscriptions.plans.status');
        Route::get('/payments/settings', [AdminPaymentController::class, 'settings'])->name('payments.settings');
        Route::put('/payments/settings', [AdminPaymentController::class, 'updateSettings'])->name('payments.settings.update');
        Route::get('/payments/{paymentTransaction}', [AdminPaymentController::class, 'show'])
            ->whereNumber('paymentTransaction')
            ->name('payments.show');
        Route::get('/payments/{paymentTransaction}/proof', [AdminPaymentController::class, 'proof'])
            ->whereNumber('paymentTransaction')
            ->name('payments.proof');
        Route::post('/payments/{paymentTransaction}/verify', [AdminPaymentController::class, 'verify'])
            ->whereNumber('paymentTransaction')
            ->name('payments.verify');
        Route::post('/transactions/{transaction}/cancel', [AdminController::class, 'cancelTransaction'])
            ->whereNumber('transaction')
            ->name('transactions.cancel');
        Route::get('/activity', [AdminController::class, 'activity'])->name('activity.index');
    });
