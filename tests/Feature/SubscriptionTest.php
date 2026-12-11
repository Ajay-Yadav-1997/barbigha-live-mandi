<?php

namespace Tests\Feature;

use App\Models\BusinessPaymentSetting;
use App\Models\CropListing;
use App\Models\Invoice;
use App\Models\ManualPaymentRequest;
use App\Models\ManualPaymentTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_premium_subscription_stays_pending_until_manual_payment_is_verified(): void
    {
        Storage::fake('private_uploads');
        config(['filesystems.private_upload_disk' => 'private_uploads']);
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'buyer')
            ->where('name', 'Buyer Premium')
            ->firstOrFail();
        $plan->update([
            'price' => 250,
            'duration_days' => 30,
            'offer_limit' => 25,
            'features' => ['More active offers'],
            'is_active' => true,
        ]);
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);

        $purchaseResponse = $this->actingAs($buyer)->post(route('subscriptions.purchase', $plan));

        $subscription = UserSubscription::query()->firstOrFail();
        $paymentRequest = ManualPaymentRequest::query()->firstOrFail();
        $purchaseResponse->assertRedirect(route('payments.subscriptions.show', $subscription));
        $this->actingAs($buyer)->get(route('subscriptions.index'))
            ->assertOk()
            ->assertSee('Buyer Premium');
        $this->actingAs($buyer)->get(route('payments.subscriptions.show', $subscription))
            ->assertOk()
            ->assertSee($paymentRequest->reference)
            ->assertSee('business@okbank');
        $this->assertSame('pending_payment', $subscription->status);
        $this->assertNull($subscription->starts_at);
        $this->assertSame('subscription', $paymentRequest->purpose);
        $this->assertNull($paymentRequest->commission_id);
        $this->assertSame($subscription->id, $paymentRequest->subscription_id);
        $this->assertSame('250.00', $paymentRequest->amount);
        $plan->update([
            'price' => 999,
            'offer_limit' => 99,
        ]);

        $this->actingAs($buyer)->post(route('payments.subscriptions.transactions.store', $subscription), [
            'utr_reference' => 'SUB123456789',
            'proof' => UploadedFile::fake()->create('subscription-proof.png', 100, 'image/png'),
        ])->assertRedirect(route('payments.subscriptions.show', $subscription));

        $payment = ManualPaymentTransaction::query()->firstOrFail();
        $this->assertSame('pending_verification', $payment->status);
        $this->assertSame('pending_payment', $subscription->fresh()->status);
        $this->actingAs($admin)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee($subscription->plan_name_snapshot);
        $this->actingAs($admin)->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Activation window')
            ->assertSee('Buyer Premium');

        $this->actingAs($admin)->post(route('admin.payments.verify', $payment), [
            'decision' => 'verified',
            'confirm_bank_credit' => 1,
        ])->assertRedirect(route('admin.payments.show', $payment));

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertNotNull($subscription->activated_at);
        $this->assertTrue($subscription->starts_at->isSameSecond(now()));
        $this->assertLessThan(60, abs($subscription->expires_at->diffInSeconds(now()->addDays(30))));
        $this->assertSame(25, $subscription->offer_limit_snapshot);
        $this->assertSame('verified', $paymentRequest->fresh()->status);
        $subscriptionReceipt = Invoice::query()
            ->where('document_type', 'subscription_receipt')
            ->firstOrFail();
        $paymentReceipt = Invoice::query()
            ->where('document_type', 'payment_receipt')
            ->firstOrFail();
        $this->assertDatabaseCount('invoices', 2);
        $this->assertSame($subscription->id, $subscriptionReceipt->user_subscription_id);
        $this->assertSame($subscription->starts_at->toDateTimeString(), $subscriptionReceipt->snapshot['activation_date']);
        $this->assertNotSame($subscriptionReceipt->document_number, $paymentReceipt->document_number);
        $this->actingAs($buyer)->get(route('documents.download', $subscriptionReceipt))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Subscription revenue collected')
            ->assertSee('₹250.00');
    }

    public function test_plan_management_is_admin_only_and_premium_plans_need_configuration_before_activation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'buyer')
            ->where('name', 'Buyer Premium')
            ->firstOrFail();

        $this->actingAs($buyer)->get(route('admin.subscriptions.index'))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.subscriptions.index'))
            ->assertOk()
            ->assertSee('Buyer Premium');
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Active subscriptions');
        $this->actingAs($admin)->patch(route('admin.subscriptions.plans.status', $plan), [
            'is_active' => true,
        ])->assertSessionHasErrors('is_active');

        $this->assertFalse($plan->fresh()->is_active);

        $this->actingAs($buyer)->post(route('subscriptions.purchase', SubscriptionPlan::query()
            ->where('target_role', 'farmer')
            ->where('name', 'Farmer Premium')
            ->firstOrFail()))
            ->assertForbidden();

        $this->actingAs($admin)->patch(route('admin.subscriptions.plans.update', $plan), [
            'name' => 'Buyer Premium',
            'price' => 250,
            'duration_days' => 30,
            'offer_limit' => 25,
            'features_text' => "More active offers\nPriority support",
        ])->assertRedirect(route('admin.subscriptions.index'));
        $this->actingAs($admin)->patch(route('admin.subscriptions.plans.status', $plan), [
            'is_active' => true,
        ])->assertRedirect(route('admin.subscriptions.index'));
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_free_plan_preserves_unlimited_existing_marketplace_access(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $subscriptions = app(SubscriptionService::class);

        $this->assertNull($subscriptions->limitsFor($farmer)['listing_limit']);
        $this->assertNull($subscriptions->limitsFor($buyer)['offer_limit']);
    }

    public function test_subscription_expiry_releases_paid_entitlement(): void
    {
        $buyer = User::factory()->create(['role' => 'buyer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'buyer')
            ->where('name', 'Buyer Premium')
            ->firstOrFail();
        $subscription = UserSubscription::query()->create([
            'user_id' => $buyer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 250,
            'duration_days' => 30,
            'features_snapshot' => ['More active offers'],
            'offer_limit_snapshot' => 25,
            'status' => 'active',
            'starts_at' => now()->subDays(31),
            'expires_at' => now()->subDay(),
            'activated_at' => now()->subDays(31),
        ]);

        $this->assertSame(1, app(SubscriptionService::class)->expireDue());
        $this->assertSame('expired', $subscription->fresh()->status);
        $this->assertNull(app(SubscriptionService::class)->currentSubscription($buyer));
    }

    public function test_verified_renewal_starts_after_current_paid_period(): void
    {
        Storage::fake('private_uploads');
        config(['filesystems.private_upload_disk' => 'private_uploads']);
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'buyer')
            ->where('name', 'Buyer Premium')
            ->firstOrFail();
        $plan->update([
            'price' => 250,
            'duration_days' => 30,
            'is_active' => true,
        ]);
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);
        $currentSubscription = UserSubscription::query()->create([
            'user_id' => $buyer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 250,
            'duration_days' => 30,
            'features_snapshot' => [],
            'status' => 'active',
            'starts_at' => now()->subDays(20),
            'expires_at' => now()->addDays(10),
            'activated_at' => now()->subDays(20),
        ]);

        $this->actingAs($buyer)->post(route('subscriptions.purchase', $plan));
        $renewal = UserSubscription::query()->latest('id')->firstOrFail();
        $paymentRequest = ManualPaymentRequest::query()->where('subscription_id', $renewal->id)->firstOrFail();
        $this->actingAs($buyer)->post(route('payments.subscriptions.transactions.store', $renewal), [
            'utr_reference' => 'SUBRENEW123',
            'proof' => UploadedFile::fake()->create('renewal.png', 100, 'image/png'),
        ]);
        $payment = ManualPaymentTransaction::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.payments.verify', $payment), [
            'decision' => 'verified',
            'confirm_bank_credit' => 1,
        ]);

        $renewal->refresh();
        $this->assertSame('active', $renewal->status);
        $this->assertSame($currentSubscription->id, $renewal->renewed_from_subscription_id);
        $this->assertTrue($renewal->starts_at->isSameSecond($currentSubscription->expires_at));
        $this->assertLessThan(60, abs($renewal->expires_at->diffInSeconds($currentSubscription->expires_at->copy()->addDays(30))));
        $this->assertSame('verified', $paymentRequest->fresh()->status);
    }

    public function test_active_plan_limits_new_farmer_listings(): void
    {
        Storage::fake('public');
        $farmer = User::factory()->create(['role' => 'farmer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'farmer')
            ->where('name', 'Farmer Premium')
            ->firstOrFail();
        UserSubscription::query()->create([
            'user_id' => $farmer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 200,
            'duration_days' => 30,
            'features_snapshot' => [],
            'listing_limit_snapshot' => 1,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
            'activated_at' => now(),
        ]);
        CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($farmer)->post(route('listings.store'), [
            'crop_name' => 'Rice',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
            'photo' => UploadedFile::fake()->create('rice.jpg', 10, 'image/jpeg'),
        ])->assertSessionHasErrors('listing_limit');

        $this->assertDatabaseCount('crop_listings', 1);
    }

    public function test_active_plan_limits_buyers_pending_offers(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'buyer')
            ->where('name', 'Buyer Premium')
            ->firstOrFail();
        UserSubscription::query()->create([
            'user_id' => $buyer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 250,
            'duration_days' => 30,
            'features_snapshot' => [],
            'offer_limit_snapshot' => 1,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
            'activated_at' => now(),
        ]);
        $firstListing = CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);
        $secondListing = CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Rice',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $firstListing), [
            'price_per_quintal' => 2100,
        ])->assertRedirect(route('listings.show', $firstListing));
        $this->actingAs($buyer)->post(route('offers.store', $secondListing), [
            'price_per_quintal' => 2100,
        ])->assertSessionHasErrors('offer_limit');

        $this->assertDatabaseCount('offers', 1);
    }

    public function test_api_listing_creation_obeys_the_farmer_plan_limit(): void
    {
        Storage::fake('public');
        config(['filesystems.upload_disk' => 'public']);
        $farmer = User::factory()->create(['role' => 'farmer']);
        $plan = SubscriptionPlan::query()
            ->where('target_role', 'farmer')
            ->where('name', 'Farmer Premium')
            ->firstOrFail();
        UserSubscription::query()->create([
            'user_id' => $farmer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 200,
            'duration_days' => 30,
            'features_snapshot' => [],
            'listing_limit_snapshot' => 1,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
            'activated_at' => now(),
        ]);
        CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);
        $token = $farmer->createToken('subscription-limit-test')->plainTextToken;

        $this->withToken($token)->post('/api/listings', [
            'crop_name' => 'Rice',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
            'photo' => UploadedFile::fake()->create('rice.jpg', 10, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('listing_limit');

        $this->assertDatabaseCount('crop_listings', 1);
    }
}
