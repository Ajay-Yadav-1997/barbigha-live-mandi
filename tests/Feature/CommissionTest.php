<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\CropListing;
use App\Models\Offer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_audit_a_commission_rule(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.commissions.rules.store'), [
                'name' => 'Farmer crop commission',
                'commission_type' => 'percentage',
                'rate' => '2.50',
                'payer_role' => 'farmer',
                'calculation_base' => 'crop_amount',
                'effective_from' => now()->toDateString(),
                'effective_until' => null,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.commissions.index'));

        $rule = CommissionRule::query()->firstOrFail();
        $this->assertSame('Farmer crop commission', $rule->name);
        $this->assertSame('2.50', $rule->rate);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_id' => $admin->id,
            'action' => 'commission.rule.created',
            'subject_type' => 'CommissionRule',
            'subject_id' => $rule->id,
        ]);
        $this->actingAs($admin)->get(route('admin.commissions.index'))->assertOk();
    }

    public function test_deal_snapshots_percentage_commission_on_crop_amount_only(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $rule = CommissionRule::create([
            'name' => 'Farmer crop commission',
            'commission_type' => 'percentage',
            'rate' => 2.50,
            'payer_role' => 'farmer',
            'calculation_base' => 'crop_amount',
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);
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
            'transport_cost' => 200,
            'loading_cost' => 100,
            'other_cost' => 50,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $transaction = Transaction::query()->firstOrFail();
        $commission = Commission::query()->firstOrFail();

        $this->assertSame($transaction->id, $commission->transaction_id);
        $this->assertSame($rule->id, $commission->commission_rule_id);
        $this->assertSame($farmer->id, $commission->payer_user_id);
        $this->assertSame('farmer', $commission->payer_role);
        $this->assertSame('crop_amount', $commission->calculation_base);
        $this->assertSame('22000.00', $commission->base_amount);
        $this->assertSame('550.00', $commission->commission_amount);
        $this->assertSame('pending', $commission->payment_status);

        $duplicateAttempt = app(CommissionService::class)->createForTransaction($transaction);
        $this->assertSame($commission->id, $duplicateAttempt->id);
        $this->assertDatabaseCount('commissions', 1);

        $rule->update(['rate' => 10]);
        $this->assertSame('2.50', $commission->fresh()->rate_snapshot);
        $this->assertSame('550.00', $commission->fresh()->commission_amount);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.commissions.index', [
                'from' => now()->toDateString(),
                'until' => now()->toDateString(),
                'status' => 'pending',
            ]))
            ->assertOk()
            ->assertSee('₹550.00')
            ->assertSee('₹0.00');
    }

    public function test_fixed_commission_can_use_the_net_deal_amount_for_the_buyer(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::create([
            'name' => 'Buyer fixed service charge',
            'commission_type' => 'fixed',
            'rate' => 500,
            'payer_role' => 'buyer',
            'calculation_base' => 'deal_net_amount',
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 1000,
            'transport_cost' => 200,
            'loading_cost' => 100,
            'other_cost' => 100,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $commission = Commission::query()->firstOrFail();
        $this->assertSame($buyer->id, $commission->payer_user_id);
        $this->assertSame('deal_net_amount', $commission->calculation_base);
        $this->assertSame('9600.00', $commission->base_amount);
        $this->assertSame('500.00', $commission->commission_amount);
    }

    public function test_future_rule_does_not_create_commission_for_an_earlier_deal(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::create([
            'name' => 'Future commission rule',
            'commission_type' => 'fixed',
            'rate' => 100,
            'payer_role' => 'farmer',
            'calculation_base' => 'crop_amount',
            'effective_from' => now()->addDay()->toDateString(),
            'is_active' => true,
        ]);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 1000,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('commissions', 0);
    }

    public function test_cancelling_a_deal_automatically_waives_its_pending_commission(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::create([
            'name' => 'Cancellation waiver rule',
            'commission_type' => 'fixed',
            'rate' => 250,
            'payer_role' => 'farmer',
            'calculation_base' => 'crop_amount',
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 1000,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $transaction = Transaction::query()->firstOrFail();
        $commission = Commission::query()->firstOrFail();
        $this->assertSame('pending', $commission->payment_status);

        $this->actingAs($buyer)
            ->post(route('transactions.cancel', $transaction), [
                'cancellation_reason' => 'Buyer no longer needs the crop.',
            ])
            ->assertRedirect(route('transactions.delivery', $transaction));

        $this->assertSame('waived', $commission->fresh()->payment_status);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'commission_waived',
            'status_type' => 'commission',
            'from_status' => 'pending',
            'to_status' => 'waived',
            'actor_user_id' => $buyer->id,
        ]);
    }

    public function test_cancelling_a_deal_does_not_claim_a_paid_commission_was_refunded(): void
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        $admin = User::factory()->create(['role' => 'admin']);
        CommissionRule::create([
            'name' => 'Buyer paid rule',
            'commission_type' => 'fixed',
            'rate' => 250,
            'payer_role' => 'buyer',
            'calculation_base' => 'crop_amount',
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ]);
        $listing = CropListing::create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 1000,
        ])->assertRedirect(route('listings.show', $listing));
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)
            ->post(route('offers.accept', $offer))
            ->assertRedirect(route('dashboard'));

        $transaction = Transaction::query()->firstOrFail();
        $commission = Commission::query()->firstOrFail();
        $commission->update(['payment_status' => 'paid']);
        $transaction->update(['delivery_status' => 'agreed']);

        $this->actingAs($admin)
            ->post(route('admin.transactions.cancel', $transaction), [
                'cancellation_reason' => 'Verified parties cannot proceed.',
            ])
            ->assertRedirect(route('admin.transactions.index'));

        $this->assertSame('paid', $commission->fresh()->payment_status);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $transaction->id,
            'event_type' => 'commission_refund_review_required',
            'status_type' => 'commission',
            'from_status' => 'paid',
            'to_status' => 'paid',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_non_admin_cannot_manage_commission_rules(): void
    {
        $buyer = User::factory()->create(['role' => 'buyer']);

        $this->actingAs($buyer)
            ->get(route('admin.commissions.index'))
            ->assertForbidden();
    }
}
