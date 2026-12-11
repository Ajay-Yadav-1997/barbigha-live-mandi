<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\CropListing;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Refund;
use App\Models\RefundCase;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_record_partial_refunds_and_only_full_return_marks_commission_refunded(): void
    {
        [$deal, $commission, $farmer, $buyer] = $this->createCancelledPaidDeal();
        $admin = User::factory()->create(['role' => 'admin']);
        $refundCase = RefundCase::query()->firstOrFail();

        $this->actingAs($admin)->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertSee($deal->deal_code)
            ->assertSee('Remaining maximum');
        $this->actingAs($buyer)->get(route('payments.commissions.show', $commission))
            ->assertOk()
            ->assertSee('Cancelled-deal refund review')
            ->assertSee('Pending review');

        $this->actingAs($admin)->post(route('admin.refunds.record', $refundCase), [
            'amount' => 100,
            'bank_reference' => 'REFUND-UTR-100',
            'confirm_bank_debit' => 1,
        ])->assertRedirect(route('admin.refunds.index'));

        $this->assertSame('partially_refunded', $refundCase->fresh()->status);
        $this->assertSame('paid', $commission->fresh()->payment_status);
        $firstRefund = Refund::query()->firstOrFail();
        $this->assertSame($admin->id, $firstRefund->recorded_by_user_id);
        $this->assertSame('refund_receipt', $firstRefund->invoice->document_type);
        $this->actingAs($admin)->get(route('admin.commissions.index'))
            ->assertOk()
            ->assertSee('₹150.00')
            ->assertSee('₹100.00');

        $this->actingAs($admin)->post(route('admin.refunds.record', $refundCase), [
            'amount' => 200,
            'bank_reference' => 'REFUND-UTR-100',
            'confirm_bank_debit' => 1,
        ])->assertSessionHasErrors('bank_reference');
        $this->actingAs($admin)->post(route('admin.refunds.record', $refundCase), [
            'amount' => 200,
            'bank_reference' => 'REFUND-UTR-200',
            'confirm_bank_debit' => 1,
        ])->assertSessionHasErrors('amount');
        $this->assertSame(1, Refund::query()->count());

        $this->actingAs($admin)->post(route('admin.refunds.record', $refundCase), [
            'amount' => 150,
            'bank_reference' => 'REFUND-UTR-150',
            'confirm_bank_debit' => 1,
            'notes' => 'Remaining commission returned after bank debit check.',
        ])->assertRedirect(route('admin.refunds.index'));

        $this->assertSame('refunded', $refundCase->fresh()->status);
        $this->assertSame('refunded', $commission->fresh()->payment_status);
        $this->assertSame(2, Refund::query()->count());
        $this->assertDatabaseHas('refund_events', [
            'refund_case_id' => $refundCase->id,
            'event_type' => 'refund_recorded',
            'from_status' => 'partially_refunded',
            'to_status' => 'refunded',
        ]);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Verified commission refunds')
            ->assertSee('₹250.00');

        $receipt = Invoice::query()->where('refund_id', $firstRefund->id)->firstOrFail();
        $this->actingAs($buyer)->get(route('documents.show', $receipt))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename='.$receipt->document_number.'.pdf');
        $this->actingAs($farmer)->get(route('documents.download', $receipt))
            ->assertForbidden();
        $this->actingAs($admin)->get(route('documents.download', $receipt))
            ->assertOk();
    }

    public function test_refund_case_can_be_closed_without_falsely_recording_a_refund(): void
    {
        [$deal, $commission] = $this->createCancelledPaidDeal();
        $admin = User::factory()->create(['role' => 'admin']);
        $refundCase = RefundCase::query()->firstOrFail();

        $this->actingAs(User::factory()->create(['role' => 'buyer']))
            ->post(route('admin.refunds.close', $refundCase), ['reason' => 'test'])
            ->assertForbidden();
        $this->actingAs($admin)->post(route('admin.refunds.close', $refundCase), [
            'reason' => 'Parties resolved the matter outside the platform.',
        ])->assertRedirect(route('admin.refunds.index'));

        $this->assertSame('closed', $refundCase->fresh()->status);
        $this->assertSame('paid', $commission->fresh()->payment_status);
        $this->assertSame('cancelled', $deal->fresh()->status);
        $this->assertDatabaseCount('refunds', 0);
        $this->assertDatabaseHas('refund_events', [
            'refund_case_id' => $refundCase->id,
            'event_type' => 'case_closed',
            'to_status' => 'closed',
        ]);
    }

    private function createCancelledPaidDeal(): array
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::query()->create([
            'name' => 'Refund workflow commission',
            'commission_type' => 'fixed',
            'rate' => 250,
            'payer_role' => 'buyer',
            'calculation_base' => 'crop_amount',
            'effective_from' => now()->toDateString(),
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
        $commission->update(['payment_status' => 'paid']);
        $this->actingAs($buyer)->post(route('transactions.cancel', $deal), [
            'cancellation_reason' => 'The parties agreed to cancel the deal.',
        ])->assertRedirect(route('transactions.delivery', $deal));

        return [$deal->fresh(), $commission->fresh(), $farmer, $buyer];
    }
}
