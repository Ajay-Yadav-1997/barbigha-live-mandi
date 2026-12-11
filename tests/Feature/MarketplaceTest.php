<?php

namespace Tests\Feature;

use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_farmer_and_buyer_can_register_and_sign_in(): void
    {
        $this->post('/register', [
            'name' => 'Local Farmer',
            'phone' => '9876543210',
            'role' => 'farmer',
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'phone' => '9876543210',
            'email' => null,
            'role' => 'farmer',
        ]);

        $this->post('/logout')->assertRedirect('/');
        $this->post('/login', [
            'login' => '9876543210',
            'password' => 'a-strong-password',
        ])->assertRedirect('/dashboard');
    }

    public function test_login_and_registration_passwords_have_visibility_toggles(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('data-password-toggle', false)
            ->assertSee('aria-controls="password"', false);

        $this->get('/register')
            ->assertOk()
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-controls="password_confirmation"', false);
    }

    public function test_farmer_can_list_crop_and_complete_offer_transaction(): void
    {
        Storage::fake('s3');
        config(['filesystems.upload_disk' => 's3']);

        $farmer = User::factory()->create([
            'role' => 'farmer',
            'district' => 'Sheikhpura',
            'village' => 'Barbigha',
        ]);

        $this->actingAs($farmer)->post('/listings', [
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'expected_price' => 2000,
            'photo' => UploadedFile::fake()->create('wheat.jpg', 10, 'image/jpeg'),
        ])->assertRedirect();

        $listing = CropListing::query()->firstOrFail();
        $this->assertSame('listed', $listing->status);
        Storage::disk('s3')->assertExists($listing->photo_path);

        $photoUrl = Storage::disk('s3')->url($listing->photo_path);
        $this->get('/market')
            ->assertOk()
            ->assertSee($photoUrl)
            ->assertSee('Photo of Wheat', false);
        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee($photoUrl);

        $buyer = User::factory()->create(['role' => 'buyer']);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2200,
            'transport_cost' => 100,
            'loading_cost' => 50,
            'other_cost' => 0,
            'message' => 'I can collect this week.',
        ])->assertRedirect(route('listings.show', $listing));

        $offer = Offer::query()->firstOrFail();
        $this->assertSame('offers_received', $listing->fresh()->status);
        $this->assertEquals(21850, (float) $offer->net_amount);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 1,
            'proposer_id' => $buyer->id,
            'recipient_id' => $farmer->id,
            'status' => 'pending',
        ]);

        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertSame('accepted', $listing->fresh()->status);
        $this->assertDatabaseHas('transactions', [
            'offer_id' => $offer->id,
            'farmer_id' => $farmer->id,
            'buyer_id' => $buyer->id,
        ]);
        $this->assertSame(1, Transaction::query()->count());
        $transaction = Transaction::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^BLM-[0-9A-HJKMNP-TV-Z]{26}$/', $transaction->deal_code);
        $dealSummary = $transaction->invoices()->where('document_type', 'deal_summary')->firstOrFail();
        $this->assertStringStartsWith('BLM-DS-', $dealSummary->document_number);
        $this->assertEquals(21850, (float) $dealSummary->snapshot['final_amount']);
        $this->assertSame($dealSummary->id, app(InvoiceService::class)->issueDealSummary($transaction)->id);
        $this->assertDatabaseCount('invoices', 1);
        $pdfPreview = $this->actingAs($farmer)->get(route('documents.show', $dealSummary));
        $pdfPreview
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $pdfPreview->assertHeader('content-disposition', 'inline; filename='.$dealSummary->document_number.'.pdf');
        $this->assertStringStartsWith('%PDF-', $pdfPreview->getContent());
        $this->actingAs($farmer)->get(route('documents.download', $dealSummary))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename='.$dealSummary->document_number.'.pdf');
        $this->actingAs(User::factory()->create(['role' => 'buyer']))
            ->get(route('documents.download', $dealSummary))
            ->assertForbidden();
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'deal_created',
            'status_type' => 'deal',
            'to_status' => 'accepted',
            'actor_user_id' => $farmer->id,
        ]);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'deal_confirmed',
            'status_type' => 'deal',
            'from_status' => 'created',
            'to_status' => 'confirmed',
            'actor_user_id' => $farmer->id,
        ]);

        $this->actingAs($farmer)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Accepted deals')
            ->assertSee($transaction->deal_code)
            ->assertSee(route('transactions.delivery', $transaction));

        $this->actingAs($buyer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee('Arrange delivery')
            ->assertSee('The buyer pays the full approved delivery fee')
            ->assertSee(route('documents.download', $dealSummary));
    }

    public function test_crop_photo_is_required_for_web_listing(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);

        $this->actingAs($farmer)->post('/listings', [
            'crop_name' => 'Wheat',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
        ])->assertSessionHasErrors('photo');

        $this->assertDatabaseCount('crop_listings', 0);
    }

    public function test_buyer_can_manage_only_approved_drivers_in_their_roster(): void
    {
        $buyer = User::factory()->create(['role' => 'buyer']);
        $driver = User::factory()->create([
            'role' => 'delivery_partner',
            'phone' => '9876543212',
            'is_verified' => true,
            'is_active' => true,
        ]);
        $unapprovedDriver = User::factory()->create([
            'role' => 'delivery_partner',
            'phone' => '9876543213',
            'is_verified' => false,
            'is_active' => true,
        ]);

        $this->actingAs($buyer)
            ->post(route('driver-roster.store'), ['phone' => $unapprovedDriver->phone])
            ->assertSessionHasErrors('phone');

        $this->actingAs($buyer)
            ->post(route('driver-roster.store'), ['phone' => $driver->phone])
            ->assertRedirect(route('driver-roster.index'));

        $this->assertDatabaseHas('dealer_delivery_drivers', [
            'dealer_id' => $buyer->id,
            'driver_id' => $driver->id,
        ]);

        $otherBuyer = User::factory()->create(['role' => 'buyer']);
        $this->actingAs($otherBuyer)
            ->delete(route('driver-roster.destroy', $driver))
            ->assertNotFound();

        $this->actingAs($buyer)
            ->get(route('driver-roster.index'))
            ->assertOk()
            ->assertSee($driver->name);

        $this->actingAs($buyer)
            ->delete(route('driver-roster.destroy', $driver))
            ->assertRedirect(route('driver-roster.index'));

        $this->assertDatabaseMissing('dealer_delivery_drivers', [
            'dealer_id' => $buyer->id,
            'driver_id' => $driver->id,
        ]);
    }

    public function test_unauthenticated_api_writes_return_401(): void
    {
        $this->postJson('/api/listings', [])->assertUnauthorized();
        $this->postJson('/api/offers', [])->assertUnauthorized();
        $this->postJson('/api/transactions/1/cancel', [])->assertUnauthorized();
    }

    public function test_api_offer_acceptance_creates_one_confirmed_deal_with_public_id(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'quality_grade' => 'A',
            'status' => 'offers_received',
        ]);
        $offer = Offer::create([
            'crop_listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'price_per_quintal' => 2200,
            'net_amount' => 22000,
            'status' => 'pending',
            'pending_recipient_id' => $farmer->id,
        ]);
        $offer->revisions()->create([
            'revision_number' => 1,
            'proposer_id' => $buyer->id,
            'recipient_id' => $farmer->id,
            'price_per_quintal' => 2200,
            'net_amount' => 22000,
            'status' => 'pending',
        ]);
        $token = $farmer->createToken('farmer-test')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson("/api/offers/{$offer->id}/accept")
            ->assertOk()
            ->assertJsonPath('transaction.status', 'accepted');
        $dealCode = $response->json('transaction.deal_code');
        $this->assertMatchesRegularExpression('/^BLM-[0-9A-HJKMNP-TV-Z]{26}$/', $dealCode);

        $this->withToken($token)
            ->postJson("/api/offers/{$offer->id}/accept")
            ->assertStatus(409);

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => Transaction::query()->value('id'),
            'event_type' => 'deal_confirmed',
            'actor_user_id' => $farmer->id,
        ]);
    }

    public function test_buyer_cannot_bid_below_the_listing_mandi_floor(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'reference_price_per_quintal' => 2200,
            'floor_price_per_quintal' => 2100,
            'quality_grade' => 'A',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)
            ->post(route('offers.store', $listing), [
                'price_per_quintal' => 2000,
            ])
            ->assertSessionHasErrors('price_per_quintal');

        $this->assertDatabaseMissing('offers', [
            'crop_listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
        ]);
    }

    public function test_buyer_edits_create_offer_revisions_instead_of_overwriting_history(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2100,
            'message' => 'First price.',
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2200,
            'message' => 'Updated price.',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertDatabaseCount('offers', 1);
        $this->assertDatabaseCount('offer_revisions', 2);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 1,
            'price_per_quintal' => '2100.00',
            'status' => 'superseded',
        ]);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 2,
            'price_per_quintal' => '2200.00',
            'status' => 'pending',
        ]);
    }

    public function test_recipient_can_reject_the_pending_revision_and_listing_reopens(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2200,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();

        $this->actingAs($farmer)
            ->post(route('offers.reject', $offer))
            ->assertRedirect(route('dashboard'));

        $this->assertSame('listed', $listing->fresh()->status);
        $this->assertDatabaseHas('offers', [
            'id' => $offer->id,
            'status' => 'rejected',
            'pending_recipient_id' => null,
        ]);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 1,
            'status' => 'rejected',
        ]);
    }

    public function test_farmer_can_counter_and_buyer_can_accept_the_exact_revision(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2200,
            'message' => 'Initial offer.',
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();

        $this->actingAs($farmer)->post(route('offers.counter', $offer), [
            'price_per_quintal' => 2300,
            'transport_cost' => 100,
            'message' => 'My counter offer.',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertSame($buyer->id, $offer->fresh()->pending_recipient_id);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 1,
            'status' => 'countered',
        ]);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 2,
            'proposer_id' => $farmer->id,
            'recipient_id' => $buyer->id,
            'price_per_quintal' => '2300.00',
            'status' => 'pending',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2400,
        ])->assertStatus(409);
        $this->assertDatabaseCount('offer_revisions', 2);

        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertStatus(409);

        $this->actingAs($buyer)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('Respond to farmer counter-offer')
            ->assertSee('My counter offer.');

        $this->actingAs($buyer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $transaction = Transaction::query()->firstOrFail();
        $this->assertSame($buyer->id, $transaction->accepted_by_user_id);
        $this->assertSame(2, $transaction->offer_revision_id);
        $this->assertSame('2300.00', $transaction->agreed_price_per_quintal);
        $this->assertDatabaseHas('offer_revisions', [
            'id' => $transaction->offer_revision_id,
            'status' => 'accepted',
        ]);
        $this->actingAs($buyer)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('Revision 2')
            ->assertSee('accepted');
    }

    public function test_api_supports_countering_and_accepting_an_offer_revision(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $offerResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/offers', [
                'crop_listing_id' => $listing->id,
                'price_per_quintal' => 2200,
            ])
            ->assertCreated();
        $offerId = $offerResponse->json('offer.id');

        $this->actingAs($farmer, 'sanctum')
            ->postJson("/api/offers/{$offerId}/counter", [
                'price_per_quintal' => 2300,
                'message' => 'Counter through API.',
            ])
            ->assertCreated()
            ->assertJsonPath('offer.pending_recipient_id', $buyer->id);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/offers/{$offerId}/accept")
            ->assertOk()
            ->assertJsonPath('transaction.offer_revision_id', 2)
            ->assertJsonPath('transaction.accepted_by_user_id', $buyer->id);
    }

    public function test_delivery_quote_is_itemized_and_farmer_must_approve_it(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $driver = User::factory()->create([
            'role' => 'delivery_partner',
            'phone' => '9876543214',
            'is_verified' => true,
            'vehicle_type' => 'Pickup',
            'vehicle_registration' => 'BR-01-1234',
        ]);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.quote', $transaction), [
                'delivery_partner_id' => $driver->id,
                'delivery_destination' => 'Barbigha',
                'delivery_distance_km' => 12.5,
                'delivery_rate_per_km' => 30,
            ])
            ->assertNotFound();

        $this->actingAs($buyer)
            ->post(route('driver-roster.store'), ['phone' => $driver->phone])
            ->assertRedirect(route('driver-roster.index'));

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.quote', $transaction), [
                'delivery_partner_id' => $driver->id,
                'delivery_destination' => 'Barbigha',
                'delivery_distance_km' => 12.5,
                'delivery_rate_per_km' => 30,
                'delivery_handling_fee' => 100,
                'delivery_toll_fee' => 50,
            ])
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'delivery_status' => 'quoted',
            'delivery_partner_id' => $driver->id,
            'delivery_partner_name' => $driver->name,
            'delivery_fee' => '525.00',
        ]);

        $this->actingAs($farmer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee('Open driving route in Google Maps');

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.accept', $transaction))
            ->assertForbidden();

        $this->actingAs($farmer)
            ->post(route('transactions.delivery.accept', $transaction))
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertSame('agreed', $transaction->fresh()->delivery_status);

        $this->actingAs($farmer)
            ->post(route('transactions.delivery.pickup', $transaction))
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertSame('picked_up', $transaction->fresh()->delivery_status);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'crop_picked_up',
            'status_type' => 'delivery',
            'from_status' => 'agreed',
            'to_status' => 'picked_up',
            'actor_user_id' => $farmer->id,
        ]);
    }

    public function test_delivery_driver_registration_stays_pending_until_admin_approval(): void
    {
        $this->post('/register', [
            'name' => 'Local Driver',
            'phone' => '9876543211',
            'role' => 'delivery_partner',
            'vehicle_type' => 'Pickup',
            'vehicle_registration' => 'BR-02-5678',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertRedirect('/dashboard');

        $driver = User::query()->where('phone', '9876543211')->firstOrFail();
        $this->assertFalse($driver->is_verified);

        $this->postJson('/api/mobile/delivery/login', [
            'login' => $driver->phone,
            'password' => 'a-strong-password',
        ])->assertUnauthorized();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.delivery-partners.verify', $driver), [
                'confirm_vehicle_check' => '1',
            ])
            ->assertRedirect(route('admin.delivery-partners.index'));

        $this->assertTrue($driver->fresh()->is_verified);

        $loginResponse = $this->postJson('/api/mobile/delivery/login', [
            'login' => $driver->phone,
            'password' => 'a-strong-password',
        ])->assertOk()->assertJsonStructure(['access_token', 'token_type', 'driver' => ['id', 'name']]);

        $accessToken = $loginResponse->json('access_token');
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->withToken($accessToken)
            ->postJson('/api/mobile/delivery/logout')
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($accessToken)
            ->getJson('/api/deliveries/assigned')
            ->assertUnauthorized();
    }

    public function test_admin_panel_pages_are_accessible_only_to_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'buyer']);

        $this->post('/login', [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        foreach ([
            '/admin',
            '/admin/users',
            '/admin/delivery-partners',
            '/admin/listings',
            '/admin/offers',
            '/admin/transactions',
            '/admin/commissions',
            '/admin/activity',
        ] as $path) {
            $this->actingAs($admin)->get($path)->assertOk();
        }

        $this->actingAs($buyer)->get('/admin')->assertForbidden();
    }

    public function test_admin_can_suspend_and_reactivate_accounts_without_suspending_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create([
            'role' => 'buyer',
            'phone' => '9876543213',
            'password' => 'buyer-password',
        ]);
        $buyerToken = $buyer->createToken('buyer-test', ['delivery:track'])->plainTextToken;
        $tokenId = $buyer->tokens()->firstOrFail()->id;

        $this->actingAs($admin)
            ->patch(route('admin.users.status', $buyer), ['is_active' => 0])
            ->assertRedirect(route('admin.users.index'));
        $this->assertFalse($buyer->fresh()->is_active);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);

        $this->actingAs($buyer)->get('/dashboard')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->withToken($buyerToken)
            ->getJson('/api/listings/my')
            ->assertUnauthorized();
        $this->app['auth']->forgetGuards();

        $this->actingAs($admin)
            ->patch(route('admin.users.status', $buyer), ['is_active' => 1])
            ->assertRedirect(route('admin.users.index'));
        $this->assertTrue($buyer->fresh()->is_active);
        $this->assertDatabaseCount('admin_activity_logs', 2);

        $this->actingAs($admin)
            ->patch(route('admin.users.status', $admin), ['is_active' => 0])
            ->assertStatus(409);
    }

    public function test_suspended_accounts_cannot_login_through_web_or_mobile_api(): void
    {
        $buyer = User::factory()->create([
            'role' => 'buyer',
            'phone' => '9876543214',
            'password' => 'buyer-password',
            'is_active' => false,
        ]);

        $this->post('/login', [
            'login' => $buyer->phone,
            'password' => 'buyer-password',
        ])->assertSessionHasErrors('login');

        $this->postJson('/api/mobile/login', [
            'login' => $buyer->phone,
            'password' => 'buyer-password',
        ])->assertUnauthorized();
    }

    public function test_admin_can_hide_and_restore_open_listings_reversibly(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Admin Moderation Pumpkin',
            'quantity_quintal' => 4,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.listings.visibility', $listing), [
                'action' => 'hide',
                'moderation_note' => 'Needs review',
            ])
            ->assertRedirect(route('admin.listings.index'));
        $this->assertTrue($listing->fresh()->is_hidden);

        $this->actingAs($buyer)
            ->get(route('listings.show', $listing))
            ->assertNotFound();
        $this->actingAs($buyer)
            ->get('/api/listings')
            ->assertOk()
            ->assertJsonMissing(['crop_name' => 'Admin Moderation Pumpkin']);

        $this->actingAs($admin)
            ->patch(route('admin.listings.visibility', $listing), ['action' => 'restore'])
            ->assertRedirect(route('admin.listings.index'));
        $this->assertFalse($listing->fresh()->is_hidden);

        $this->actingAs($buyer)
            ->get(route('listings.show', $listing))
            ->assertOk();
        $this->assertDatabaseHas('admin_activity_logs', [
            'subject_type' => 'CropListing',
            'subject_id' => $listing->id,
            'action' => 'listing.hidden',
        ]);
    }

    public function test_driver_location_tracking_requires_consent_and_is_limited_to_delivery_participants(): void
    {
        $farmer = User::factory()->create([
            'role' => 'farmer',
            'phone' => '9876543212',
            'password' => 'farmer-password',
        ]);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $driver = User::factory()->create([
            'role' => 'delivery_partner',
            'is_verified' => true,
        ]);
        $outsider = User::factory()->create(['role' => 'buyer']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);
        $transaction->update([
            'delivery_status' => 'agreed',
            'delivery_partner_id' => $driver->id,
        ]);
        $token = $driver->createToken('test-driver', ['delivery:track'])->plainTextToken;
        $this->withToken($token)
            ->getJson('/api/deliveries/assigned')
            ->assertOk()
            ->assertJsonPath('deliveries.0.id', $transaction->id)
            ->assertJsonPath('deliveries.0.deal_code', $transaction->deal_code);

        $this->withToken($token)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/start", [
                'latitude' => 25.0,
                'longitude' => 85.7,
            ])
            ->assertUnprocessable();
        $this->assertDatabaseCount('delivery_locations', 0);

        $this->withToken($token)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/start", [
                'consent' => true,
                'latitude' => 25.0,
                'longitude' => 85.7,
                'accuracy_m' => 12.5,
            ])
            ->assertCreated();

        $this->assertDatabaseCount('delivery_locations', 1);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/location", [
                'latitude' => 25.05,
                'longitude' => 85.75,
                'accuracy_m' => 8,
            ])
            ->assertCreated();
        $this->assertDatabaseCount('delivery_locations', 2);

        $this->app['auth']->forgetGuards();
        $farmerLogin = $this->postJson('/api/mobile/login', [
            'login' => $farmer->phone,
            'password' => 'farmer-password',
        ])->assertOk()->assertJsonPath('user.role', 'farmer');
        $farmerToken = $farmerLogin->json('access_token');
        $this->app['auth']->forgetGuards();
        $this->withToken($farmerToken)
            ->getJson("/api/deliveries/{$transaction->id}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking_active', true);
        $buyerToken = $buyer->createToken('test-buyer', ['delivery:track'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($buyerToken)
            ->getJson("/api/deliveries/{$transaction->id}/tracking")
            ->assertOk()
            ->assertJsonCount(2, 'locations');
        $outsiderToken = $outsider->createToken('test-outsider', ['delivery:track'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($outsiderToken)
            ->getJson("/api/deliveries/{$transaction->id}/tracking")
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/stop")
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/location", [
                'latitude' => 25.1,
                'longitude' => 85.8,
            ])
            ->assertStatus(409);

        $unassignedDriver = User::factory()->create([
            'role' => 'delivery_partner',
            'is_verified' => true,
        ]);
        $unassignedToken = $unassignedDriver->createToken('unassigned-driver', ['delivery:track'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($unassignedToken)
            ->postJson("/api/deliveries/{$transaction->id}/tracking/start", [
                'consent' => true,
                'latitude' => 25.0,
                'longitude' => 85.7,
            ])
            ->assertForbidden();
    }

    public function test_delivery_tracking_web_map_is_visible_to_participants_and_driver_can_share_location(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $driver = User::factory()->create([
            'role' => 'delivery_partner',
            'is_verified' => true,
            'is_active' => true,
        ]);
        $outsider = User::factory()->create(['role' => 'buyer']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);
        $transaction->update([
            'delivery_status' => 'agreed',
            'delivery_partner_id' => $driver->id,
            'delivery_destination' => 'Barbigha Market',
        ]);

        $this->actingAs($farmer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee('data-delivery-tracking', false)
            ->assertSee('Live driver location');

        $this->actingAs($driver)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee('Start live sharing');

        $this->actingAs($buyer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertDontSee('Start live sharing');

        $this->actingAs($outsider)
            ->getJson(route('transactions.delivery.tracking', $transaction))
            ->assertForbidden();

        $this->actingAs($driver)
            ->postJson(route('transactions.delivery.tracking.start', $transaction), [
                'latitude' => 25.0,
                'longitude' => 85.7,
            ])
            ->assertUnprocessable();

        $this->actingAs($driver)
            ->postJson(route('transactions.delivery.tracking.start', $transaction), [
                'consent' => true,
                'latitude' => 25.0,
                'longitude' => 85.7,
                'accuracy_m' => 10,
            ])
            ->assertCreated();

        $this->actingAs($buyer)
            ->getJson(route('transactions.delivery.tracking', $transaction))
            ->assertOk()
            ->assertJsonPath('tracking_active', true)
            ->assertJsonCount(1, 'locations');

        $this->actingAs($driver)
            ->postJson(route('transactions.delivery.tracking.stop', $transaction))
            ->assertOk();

        $this->actingAs($farmer)
            ->getJson(route('transactions.delivery.tracking', $transaction))
            ->assertOk()
            ->assertJsonPath('tracking_active', false)
            ->assertJsonCount(1, 'locations');
    }

    public function test_buyer_records_driver_payment_only_after_delivery_proof(): void
    {
        Storage::fake('public');
        config(['filesystems.upload_disk' => 'public']);

        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);
        $transaction->update([
            'status' => 'pickup_scheduled',
            'delivery_status' => 'picked_up',
            'delivery_fee' => 500,
            'delivery_partner_name' => 'Local Driver',
        ]);

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.payment', $transaction), [
                'delivery_payment_method' => 'cash',
            ])
            ->assertStatus(409);

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.complete', $transaction), [
                'delivery_proof' => UploadedFile::fake()->create('proof.jpg', 10, 'image/jpeg'),
            ])
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertSame('delivered', $transaction->fresh()->delivery_status);
        $this->assertSame('completed', $transaction->fresh()->status);
        $this->assertSame('completed', $transaction->listing->fresh()->status);
        Storage::disk('public')->assertExists($transaction->fresh()->delivery_proof_path);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'delivery_completed',
            'status_type' => 'delivery',
            'from_status' => 'picked_up',
            'to_status' => 'delivered',
            'actor_user_id' => $buyer->id,
        ]);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'deal_completed',
            'status_type' => 'deal',
            'from_status' => 'pickup_scheduled',
            'to_status' => 'completed',
            'actor_user_id' => $buyer->id,
        ]);

        $this->actingAs($buyer)
            ->post(route('transactions.delivery.payment', $transaction), [
                'delivery_payment_method' => 'upi',
                'delivery_payment_reference' => 'UPI-TEST-123',
            ])
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'delivery_status' => 'paid',
            'delivery_payment_method' => 'upi',
            'delivery_payment_reference' => 'UPI-TEST-123',
        ]);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'driver_payment_recorded',
            'status_type' => 'delivery',
            'from_status' => 'delivered',
            'to_status' => 'paid',
            'actor_user_id' => $buyer->id,
        ]);

        $this->actingAs($buyer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee('Payment recorded by the buyer; not verified by the platform.');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.transactions.cancel', $transaction), [
                'cancellation_reason' => 'Attempt after delivery',
            ])
            ->assertStatus(409);
    }

    public function test_buyer_can_cancel_deal_before_delivery_quote_approval(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $outsider = User::factory()->create(['role' => 'buyer']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);

        $this->actingAs($buyer)
            ->get(route('transactions.delivery', $transaction))
            ->assertOk()
            ->assertSee($transaction->deal_code)
            ->assertSee('Cancel deal');

        $this->actingAs($outsider)
            ->post(route('transactions.cancel', $transaction), [
                'cancellation_reason' => 'Unauthorized cancellation.',
            ])
            ->assertForbidden();

        $this->actingAs($buyer)
            ->post(route('transactions.cancel', $transaction), [
                'cancellation_reason' => 'Unable to arrange storage.',
            ])
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'status' => 'cancelled',
            'delivery_status' => 'cancelled',
            'cancellation_reason' => 'Unable to arrange storage.',
            'cancelled_by_user_id' => $buyer->id,
        ]);
        $this->assertSame('cancelled', $transaction->listing->fresh()->status);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'deal_cancelled',
            'from_status' => 'accepted',
            'to_status' => 'cancelled',
            'actor_user_id' => $buyer->id,
        ]);
    }

    public function test_buyer_can_cancel_deal_from_the_mobile_api(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);
        $token = $buyer->createToken('buyer-test')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/transactions/{$transaction->id}/cancel", [
                'cancellation_reason' => 'Unable to arrange transport.',
            ])
            ->assertOk()
            ->assertJsonPath('deal_code', $transaction->deal_code)
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame('cancelled', $transaction->fresh()->status);
    }

    public function test_only_admin_can_cancel_after_delivery_quote_is_approved(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $transaction = $this->createAcceptedTransaction($farmer, $buyer);
        $transaction->update([
            'status' => 'pickup_scheduled',
            'delivery_status' => 'agreed',
        ]);

        $this->actingAs($farmer)
            ->post(route('transactions.cancel', $transaction), [
                'cancellation_reason' => 'Changed my mind.',
            ])
            ->assertStatus(409);
        $this->assertSame('pickup_scheduled', $transaction->fresh()->status);

        $this->actingAs($admin)
            ->get(route('admin.transactions.index'))
            ->assertOk()
            ->assertSee($transaction->deal_code)
            ->assertSee('Cancel deal');

        $this->actingAs($admin)
            ->post(route('admin.transactions.cancel', $transaction), [
                'cancellation_reason' => 'Verified parties cannot proceed.',
            ])
            ->assertRedirect(route('admin.transactions.index'));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'status' => 'cancelled',
            'delivery_status' => 'cancelled',
            'cancelled_by_user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_id' => $admin->id,
            'action' => 'deal.cancelled',
            'subject_type' => 'Transaction',
            'subject_id' => $transaction->id,
        ]);
    }

    public function test_only_farmers_can_publish_and_cancel_their_own_listings(): void
    {
        $buyer = User::factory()->create(['role' => 'buyer']);

        $this->actingAs($buyer)->post('/listings', [
            'crop_name' => 'Wheat',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
        ])->assertForbidden();

        $farmer = User::factory()->create(['role' => 'farmer']);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Rice',
            'quantity_quintal' => 5,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)
            ->post(route('listings.cancel', $listing))
            ->assertForbidden();

        $this->actingAs($farmer)
            ->post(route('listings.cancel', $listing))
            ->assertRedirect(route('dashboard'));

        $this->assertSame('cancelled', $listing->fresh()->status);
    }

    private function createAcceptedTransaction(User $farmer, User $buyer): Transaction
    {
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'accepted',
        ]);

        $offer = Offer::create([
            'crop_listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'price_per_quintal' => 2200,
            'net_amount' => 22000,
            'status' => 'accepted',
        ]);

        return Transaction::create([
            'crop_listing_id' => $listing->id,
            'offer_id' => $offer->id,
            'farmer_id' => $farmer->id,
            'buyer_id' => $buyer->id,
            'agreed_price_per_quintal' => 2200,
            'agreed_quantity' => 10,
            'final_amount' => 22000,
            'status' => 'accepted',
        ]);
    }
}
