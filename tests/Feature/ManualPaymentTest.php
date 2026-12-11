<?php

namespace Tests\Feature;

use App\Models\BusinessPaymentSetting;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\CropListing;
use App\Models\Invoice;
use App\Models\ManualPaymentRequest;
use App\Models\ManualPaymentTransaction;
use App\Models\Offer;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_configures_a_verified_business_upi_id_and_audits_the_change(): void
    {
        Storage::fake('public');
        config(['filesystems.upload_disk' => 'public']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.payments.settings.update'), [
                'upi_id' => 'business@okbank',
                'qr_image' => UploadedFile::fake()->create('business-qr.png', 100, 'image/png'),
            ])
            ->assertRedirect(route('admin.payments.settings'));

        $settings = BusinessPaymentSetting::query()->firstOrFail();
        $this->assertSame('business@okbank', $settings->upi_id);
        Storage::disk('public')->assertExists($settings->qr_image_path);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_id' => $admin->id,
            'action' => 'payment.settings.updated',
            'subject_type' => 'BusinessPaymentSetting',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.payments.settings.update'), ['upi_id' => 'not-a-upi-id'])
            ->assertSessionHasErrors('upi_id');
    }

    public function test_commission_payment_stays_pending_until_admin_confirms_actual_bank_credit(): void
    {
        Storage::fake('private_uploads');
        config(['filesystems.private_upload_disk' => 'private_uploads']);
        $admin = User::factory()->create(['role' => 'admin']);
        [$commission, $farmer, $buyer] = $this->createCommission();
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);

        $this->actingAs($buyer)
            ->post(route('payments.commissions.request', $commission), ['amount' => '0.01'])
            ->assertRedirect(route('payments.commissions.show', $commission));

        $paymentRequest = ManualPaymentRequest::query()->firstOrFail();
        $this->actingAs($buyer)
            ->post(route('payments.commissions.request', $commission), ['amount' => '999999'])
            ->assertRedirect(route('payments.commissions.show', $commission));
        $this->assertDatabaseCount('payment_requests', 1);
        $this->assertSame($buyer->id, $paymentRequest->user_id);
        $this->assertSame('commission', $paymentRequest->purpose);
        $this->assertSame($commission->commission_amount, $paymentRequest->amount);
        $this->assertSame('business@okbank', $paymentRequest->upi_id_snapshot);
        $this->assertStringStartsWith('BLM-PAY-', $paymentRequest->reference);
        BusinessPaymentSetting::query()->firstOrFail()->update(['upi_id' => 'new-business@okbank']);

        $this->actingAs($buyer)
            ->get(route('payments.commissions.show', $commission))
            ->assertOk()
            ->assertSee($paymentRequest->reference)
            ->assertSee('business@okbank')
            ->assertDontSee('new-business@okbank')
            ->assertSee('does not mark this payment as paid');

        $this->actingAs($buyer)
            ->post(route('payments.requests.transactions.store', $paymentRequest), [
                'utr_reference' => ' upi123456789 ',
                'proof' => UploadedFile::fake()->create('payment-proof.png', 100, 'image/png'),
            ])
            ->assertRedirect(route('payments.commissions.show', $commission));

        $paymentTransaction = ManualPaymentTransaction::query()->firstOrFail();
        $this->assertSame('UPI123456789', $paymentTransaction->utr_reference);
        $this->assertSame('pending_verification', $paymentTransaction->status);
        $this->assertSame('pending', $commission->fresh()->payment_status);
        Storage::disk('private_uploads')->assertExists($paymentTransaction->proof_path);
        Storage::disk('public')->assertMissing($paymentTransaction->proof_path);

        $this->actingAs($buyer)
            ->get(route('admin.payments.proof', $paymentTransaction))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.payments.proof', $paymentTransaction))
            ->assertOk();
        $this->actingAs($admin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee($paymentRequest->reference)
            ->assertSee('₹250.00');
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Payments awaiting verification')
            ->assertSee('₹250.00');

        $this->actingAs($admin)
            ->post(route('admin.payments.verify', $paymentTransaction), [
                'decision' => 'verified',
            ])
            ->assertSessionHasErrors('confirm_bank_credit');
        $this->assertSame('pending', $commission->fresh()->payment_status);

        $this->actingAs($admin)
            ->post(route('admin.payments.verify', $paymentTransaction), [
                'decision' => 'verified',
                'confirm_bank_credit' => 1,
                'notes' => 'Credit matched in business bank account.',
            ])
            ->assertRedirect(route('admin.payments.show', $paymentTransaction));

        $this->assertSame('paid', $commission->fresh()->payment_status);
        $this->assertDatabaseCount('refund_cases', 0);
        $this->assertSame('verified', $paymentRequest->fresh()->status);
        $this->assertSame('verified', $paymentTransaction->fresh()->status);
        $this->assertDatabaseHas('payment_verifications', [
            'payment_transaction_id' => $paymentTransaction->id,
            'admin_user_id' => $admin->id,
            'decision' => 'verified',
        ]);
        $commissionReceipt = Invoice::query()
            ->where('document_type', 'commission_receipt')
            ->firstOrFail();
        $paymentReceipt = Invoice::query()
            ->where('document_type', 'payment_receipt')
            ->firstOrFail();
        $this->assertSame(2, $paymentTransaction->invoices()->count());
        $this->assertSame($paymentTransaction->id, $commissionReceipt->payment_transaction_id);
        $this->assertSame('UPI123456789', $commissionReceipt->snapshot['utr_reference']);
        $this->assertEquals((float) $paymentRequest->amount, (float) $paymentReceipt->snapshot['amount']);
        $this->actingAs($buyer)->get(route('documents.download', $commissionReceipt))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($farmer)->get(route('documents.download', $commissionReceipt))
            ->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'buyer']))
            ->get(route('documents.download', $commissionReceipt))
            ->assertForbidden();
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $commission->transaction_id,
            'event_type' => 'commission_payment_verified',
            'to_status' => 'paid',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_rejected_payment_can_be_resubmitted_but_duplicate_utr_is_blocked(): void
    {
        Storage::fake('private_uploads');
        config(['filesystems.private_upload_disk' => 'private_uploads']);
        $admin = User::factory()->create(['role' => 'admin']);
        [, , $buyer] = $this->createCommission();
        $commission = Commission::query()->firstOrFail();
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);

        $this->actingAs($buyer)->post(route('payments.commissions.request', $commission));
        $paymentRequest = ManualPaymentRequest::query()->firstOrFail();

        $this->actingAs($buyer)->post(route('payments.requests.transactions.store', $paymentRequest), [
            'utr_reference' => 'UPI123456789',
            'proof' => UploadedFile::fake()->create('proof-1.png', 100, 'image/png'),
        ]);
        $firstSubmission = ManualPaymentTransaction::query()->firstOrFail();

        $this->actingAs($admin)->post(route('admin.payments.verify', $firstSubmission), [
            'decision' => 'rejected',
            'notes' => 'No matching bank credit.',
        ])->assertRedirect(route('admin.payments.show', $firstSubmission))
            ->assertSessionHasNoErrors();
        $this->assertSame('rejected', $firstSubmission->fresh()->status);
        $this->assertSame('pending', $paymentRequest->fresh()->status);
        $this->assertSame('pending', $commission->fresh()->payment_status);

        $this->actingAs($buyer)
            ->from(route('payments.commissions.show', $commission))
            ->post(route('payments.requests.transactions.store', $paymentRequest), [
                'utr_reference' => 'upi123456789',
                'proof' => UploadedFile::fake()->create('proof-duplicate.png', 100, 'image/png'),
            ])
            ->assertSessionHasErrors('utr_reference');

        $this->actingAs($buyer)
            ->post(route('payments.requests.transactions.store', $paymentRequest), [
                'utr_reference' => 'UPI987654321',
                'proof' => UploadedFile::fake()->create('proof-2.png', 100, 'image/png'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('payment_transactions', 2);
        $this->assertDatabaseCount('payment_verifications', 1);
        $this->assertSame('pending', $commission->fresh()->payment_status);
    }

    public function test_payment_verified_after_deal_cancellation_is_flagged_for_refund_review(): void
    {
        Storage::fake('private_uploads');
        config(['filesystems.private_upload_disk' => 'private_uploads']);
        $admin = User::factory()->create(['role' => 'admin']);
        [$commission, , $buyer] = $this->createCommission();
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);

        $this->actingAs($buyer)->post(route('payments.commissions.request', $commission));
        $paymentRequest = ManualPaymentRequest::query()->firstOrFail();
        $this->actingAs($buyer)->post(route('payments.requests.transactions.store', $paymentRequest), [
            'utr_reference' => 'UPI123456789',
            'proof' => UploadedFile::fake()->create('proof.png', 100, 'image/png'),
        ]);
        $paymentTransaction = ManualPaymentTransaction::query()->firstOrFail();

        $deal = Transaction::query()->findOrFail($commission->transaction_id);
        $this->actingAs($buyer)->post(route('transactions.cancel', $deal), [
            'cancellation_reason' => 'The parties agreed to cancel.',
        ])->assertRedirect();
        $this->assertSame('waived', $commission->fresh()->payment_status);

        $this->actingAs($admin)->post(route('admin.payments.verify', $paymentTransaction), [
            'decision' => 'verified',
            'confirm_bank_credit' => 1,
        ])->assertRedirect();

        $this->assertSame('paid', $commission->fresh()->payment_status);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $deal->id,
            'event_type' => 'commission_payment_verified_after_cancellation',
            'from_status' => 'waived',
            'to_status' => 'paid',
            'actor_user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('deal_events', [
            'transaction_id' => $deal->id,
            'event_type' => 'commission_refund_review_required',
            'from_status' => 'paid',
            'to_status' => 'paid',
            'actor_user_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('refund_cases', [
            'commission_id' => $commission->id,
            'status' => 'pending_review',
        ]);
    }

    public function test_only_the_commission_payer_can_create_or_view_a_payment_request(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$commission, , $buyer] = $this->createCommission();
        $otherBuyer = User::factory()->create(['role' => 'buyer']);
        BusinessPaymentSetting::query()->create([
            'upi_id' => 'business@okbank',
            'updated_by_user_id' => $admin->id,
        ]);

        $this->actingAs($otherBuyer)
            ->get(route('payments.commissions.show', $commission))
            ->assertForbidden();

        $this->actingAs($otherBuyer)
            ->post(route('payments.commissions.request', $commission))
            ->assertForbidden();

        $this->assertDatabaseCount('payment_requests', 0);
        $this->assertSame('buyer', $buyer->role);
    }

    private function createCommission(): array
    {
        $farmer = User::factory()->create(['role' => 'farmer']);
        $buyer = User::factory()->create(['role' => 'buyer']);
        CommissionRule::query()->create([
            'name' => 'Manual UPI test commission',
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

        $transaction = Transaction::query()->firstOrFail();
        $commission = Commission::query()->where('transaction_id', $transaction->id)->firstOrFail();

        return [$commission, $farmer, $buyer];
    }
}
