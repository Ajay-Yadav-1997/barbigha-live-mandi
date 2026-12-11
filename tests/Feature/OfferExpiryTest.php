<?php

namespace Tests\Feature;

use App\Models\CropListing;
use App\Models\Offer;
use App\Models\OfferRevision;
use App\Models\User;
use App\Services\OfferExpiryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfferExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_expires_due_offer_and_reopens_listing_without_other_pending_offers(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [$listing, $offer] = $this->createOffer();

        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());

        $this->assertSame(1, app(OfferExpiryService::class)->expireDue());
        $this->assertSame(0, app(OfferExpiryService::class)->expireDue());
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertNull($offer->fresh()->pending_recipient_id);
        $this->assertSame('expired', $offer->revisions()->firstOrFail()->status);
        $this->assertNotNull($offer->revisions()->firstOrFail()->responded_at);
        $this->assertSame('listed', $listing->fresh()->status);
    }

    public function test_stale_offer_cannot_be_accepted_and_expiry_is_committed(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [$listing, $offer, $farmer] = $this->createOffer();

        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());

        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertSessionHasErrors('offer');

        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame('expired', $offer->revisions()->firstOrFail()->status);
        $this->assertSame('listed', $listing->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_expired_offer_thread_can_receive_a_new_buyer_revision(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [$listing, $offer, , $buyer] = $this->createOffer();

        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2200,
            'message' => 'Updated after the old offer expired.',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertSame('pending', $offer->fresh()->status);
        $this->assertSame('farmer', $offer->pendingRecipient->role);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 1,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('offer_revisions', [
            'offer_id' => $offer->id,
            'revision_number' => 2,
            'status' => 'pending',
            'price_per_quintal' => '2200.00',
        ]);
        $this->assertLessThan(
            60,
            abs($offer->fresh()->expires_at->diffInSeconds(now()->copy()->addDays(3)))
        );
        $this->assertSame('offers_received', $listing->fresh()->status);
    }

    public function test_buyer_can_submit_a_new_offer_after_scheduler_expires_the_old_one(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [$listing, , , $buyer] = $this->createOffer();
        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());
        app(OfferExpiryService::class)->expireDue();

        $this->actingAs($buyer)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('Submit a new offer')
            ->assertSee('Submit new offer');
    }

    public function test_legacy_offer_without_expiry_timestamp_uses_its_creation_date(): void
    {
        [$listing, $offer] = $this->createOffer();
        $offer->forceFill([
            'expires_at' => null,
            'created_at' => now()->subDays(4),
        ])->saveQuietly();
        $listing->update(['status' => 'offers_received']);

        $this->assertSame(1, app(OfferExpiryService::class)->expireDue());
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame('listed', $listing->fresh()->status);
    }

    public function test_farmer_cannot_counter_an_expired_offer(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [, $offer, $farmer] = $this->createOffer();

        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());

        $this->actingAs($farmer)
            ->post(route('offers.counter', $offer), [
                'price_per_quintal' => 2150,
            ])
            ->assertSessionHasErrors('offer');

        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame(1, OfferRevision::query()->where('offer_id', $offer->id)->count());
    }

    public function test_farmer_cannot_decline_an_expired_offer(): void
    {
        $createdAt = now();
        $this->travelTo($createdAt);
        [, $offer, $farmer] = $this->createOffer();

        $this->travelTo($createdAt->copy()->addDays(3)->addSecond());

        $this->actingAs($farmer)
            ->post(route('offers.reject', $offer))
            ->assertSessionHasErrors('offer');

        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame('expired', $offer->revisions()->firstOrFail()->status);
    }

    private function createOffer(): array
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $listing = CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 2100,
        ])->assertRedirect(route('listings.show', $listing));

        $offer = Offer::query()->firstOrFail();

        return [$listing, $offer, $farmer, $buyer];
    }
}
