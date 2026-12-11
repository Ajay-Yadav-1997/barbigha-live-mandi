<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\CropListing;
use App\Models\ManualPaymentRequest;
use App\Models\ManualPaymentTransaction;
use App\Models\Offer;
use App\Models\PaymentVerification;
use App\Models\Refund;
use App\Models\RefundCase;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRevenueReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_date_filtered_revenue_by_month_and_cash_event_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$commission, $buyer] = $this->createDealWithCommission();
        $commission->update([
            'payment_status' => 'paid',
            'calculated_at' => '2026-03-05 10:00:00',
        ]);

        $this->recordVerifiedPayment($commission, null, $buyer, $admin, 'commission', 250, '2026-04-03 12:00:00');
        $this->recordVerifiedSubscriptionPayment($buyer, $admin);
        $refundCase = RefundCase::query()->create([
            'commission_id' => $commission->id,
            'opened_by_user_id' => $buyer->id,
            'reason' => 'Test refund case',
            'status' => 'partially_refunded',
        ]);
        Refund::query()->create([
            'refund_case_id' => $refundCase->id,
            'amount' => 50,
            'bank_reference' => 'REPORT-REFUND-1',
            'recorded_by_user_id' => $admin->id,
            'refunded_at' => '2026-05-10 09:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.revenue', [
                'start_date' => '2026-03-01',
                'end_date' => '2026-05-31',
                'period' => 'monthly',
            ]))
            ->assertOk()
            ->assertSee('Monthly breakdown')
            ->assertSee('March 2026')
            ->assertSee('April 2026')
            ->assertSee('May 2026')
            ->assertSee('₹250.00')
            ->assertSee('₹75.00')
            ->assertSee('₹50.00')
            ->assertSee('₹275.00');
    }

    public function test_revenue_reports_are_admin_only_and_reject_invalid_ranges(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'farmer']))
            ->get(route('admin.reports.revenue'))
            ->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.reports.revenue', [
                'start_date' => '2026-05-02',
                'end_date' => '2026-05-01',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_report_supports_daily_weekly_monthly_and_yearly_grouping(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ranges = [
            ['daily', '2026-03-01', '2026-03-02', ['01 Mar 2026', '02 Mar 2026']],
            ['weekly', '2026-03-03', '2026-03-04', ['02 Mar - 08 Mar 2026']],
            ['yearly', '2025-11-18', '2026-01-03', ['2025', '2026']],
        ];

        foreach ($ranges as [$period, $startDate, $endDate, $labels]) {
            $response = $this->actingAs($admin)->get(route('admin.reports.revenue', [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'period' => $period,
            ]))->assertOk();

            foreach ($labels as $label) {
                $response->assertSee($label);
            }
        }
    }

    private function createDealWithCommission(): array
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::query()->create([
            'name' => 'Revenue report commission',
            'commission_type' => 'fixed',
            'rate' => 250,
            'payer_role' => 'buyer',
            'calculation_base' => 'crop_amount',
            'effective_from' => '2026-01-01',
            'is_active' => true,
        ]);
        $listing = CropListing::query()->create([
            'farmer_id' => $farmer->id,
            'crop_name' => 'Wheat',
            'quantity_quintal' => 10,
            'village' => 'Barbigha',
            'district' => 'Sheikhpura',
            'status' => 'listed',
        ]);

        $this->actingAs($buyer)->post(route('offers.store', $listing), [
            'price_per_quintal' => 1000,
        ])->assertRedirect();
        $offer = Offer::query()->firstOrFail();
        $this->actingAs($farmer)->post(route('offers.accept', $offer))->assertRedirect();

        $deal = Transaction::query()->firstOrFail();
        $commission = Commission::query()->where('transaction_id', $deal->id)->firstOrFail();

        return [$commission, $buyer];
    }

    private function recordVerifiedPayment(
        ?Commission $commission,
        ?UserSubscription $subscription,
        User $payer,
        User $admin,
        string $purpose,
        float $amount,
        string $reviewedAt,
    ): void {
        $request = ManualPaymentRequest::query()->create([
            'reference' => 'REPORT-PAY-'.$purpose,
            'user_id' => $payer->id,
            'commission_id' => $purpose === 'commission' ? $commission->id : null,
            'subscription_id' => $subscription?->id,
            'purpose' => $purpose,
            'amount' => $amount,
            'upi_id_snapshot' => 'verified@upi',
            'status' => 'verified',
        ]);
        $payment = ManualPaymentTransaction::query()->create([
            'payment_request_id' => $request->id,
            'submitted_by_user_id' => $payer->id,
            'utr_reference' => 'REPORT-UTR-'.$purpose,
            'proof_path' => 'reports/test.png',
            'status' => 'verified',
            'submitted_at' => $reviewedAt,
        ]);
        PaymentVerification::query()->create([
            'payment_transaction_id' => $payment->id,
            'admin_user_id' => $admin->id,
            'decision' => 'verified',
            'reviewed_at' => $reviewedAt,
        ]);
    }

    private function recordVerifiedSubscriptionPayment(User $buyer, User $admin): void
    {
        $plan = SubscriptionPlan::query()->create([
            'name' => 'Report Premium',
            'target_role' => 'buyer',
            'price' => 75,
            'duration_days' => 30,
            'is_free' => false,
            'is_active' => true,
        ]);
        $subscription = UserSubscription::query()->create([
            'user_id' => $buyer->id,
            'subscription_plan_id' => $plan->id,
            'plan_name_snapshot' => $plan->name,
            'price_paid' => 75,
            'duration_days' => 30,
            'status' => 'active',
            'starts_at' => '2026-04-04 12:00:00',
            'expires_at' => '2026-05-04 12:00:00',
            'activated_at' => '2026-04-04 12:00:00',
        ]);

        $this->recordVerifiedPayment(null, $subscription, $buyer, $admin, 'subscription', 75, '2026-04-04 12:00:00');
    }
}
