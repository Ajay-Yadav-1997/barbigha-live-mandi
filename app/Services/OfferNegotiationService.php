<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\Offer;
use App\Models\OfferRevision;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfferNegotiationService
{
    public function __construct(
        private CommissionService $commissions,
        private OfferExpiryService $expiry,
        private SubscriptionService $subscriptions,
        private InvoiceService $invoices,
    ) {}

    public function submitBuyerOffer(CropListing $listing, User $buyer, array $data): Offer
    {
        abort_unless($buyer->role === 'buyer', 403);

        return DB::transaction(function () use ($listing, $buyer, $data): Offer {
            $lockedBuyer = User::query()->lockForUpdate()->findOrFail($buyer->id);
            abort_unless($lockedBuyer->role === 'buyer', 403);
            $lockedListing = CropListing::query()->lockForUpdate()->findOrFail($listing->id);
            abort_if($lockedListing->is_hidden, 404);
            abort_unless($lockedListing->farmer_id !== $lockedBuyer->id, 403, 'You cannot make an offer on your own listing.');
            abort_unless(\in_array($lockedListing->status, ['listed', 'offers_received'], true), 409, 'This listing is no longer open for offers.');
            $this->assertMinimumPrice($lockedListing, (float) $data['price_per_quintal']);

            $offer = Offer::query()
                ->where('crop_listing_id', $lockedListing->id)
                ->where('buyer_id', $lockedBuyer->id)
                ->lockForUpdate()
                ->first();

            $this->subscriptions->assertCanCreateOffer(
                $lockedBuyer,
                ! $offer || $offer->status !== 'pending',
            );

            if ($offer && $offer->status === 'pending') {
                if (! $this->expiry->expireIfDueLocked($lockedListing, $offer)) {
                    abort_unless(
                        $offer->pending_recipient_id === $lockedListing->farmer_id,
                        409,
                        'Respond to the farmer’s counter-offer before submitting another offer.'
                    );

                    $previousRevision = $this->pendingRevision($offer);
                    abort_unless(
                        $previousRevision->proposer_id === $lockedBuyer->id,
                        409,
                        'This offer is waiting for the buyer to respond.'
                    );
                    $previousRevision->update([
                        'status' => 'superseded',
                        'responded_at' => now(),
                    ]);
                }
            }

            if ($offer && $offer->status !== 'pending') {
                abort_unless(
                    \in_array($offer->status, ['rejected', 'expired', 'withdrawn'], true),
                    409,
                    'This offer can no longer be changed.'
                );
            }

            $proposal = $this->proposal($lockedListing, $data);
            $recipient = User::query()->findOrFail($lockedListing->farmer_id);

            if (! $offer) {
                $offer = Offer::query()->create([
                    'crop_listing_id' => $lockedListing->id,
                    'buyer_id' => $lockedBuyer->id,
                    ...$proposal,
                    'status' => 'pending',
                    'pending_recipient_id' => $recipient->id,
                    'expires_at' => now()->addDays(3),
                ]);
            } else {
                $offer->update([
                    ...$proposal,
                    'status' => 'pending',
                    'pending_recipient_id' => $recipient->id,
                    'expires_at' => now()->addDays(3),
                ]);
            }

            $this->createRevision($offer, $lockedBuyer, $recipient, $proposal);

            if ($lockedListing->status === 'listed') {
                $lockedListing->update(['status' => 'offers_received']);
            }

            return $offer->fresh(['buyer', 'pendingRecipient', 'revisions.proposer', 'revisions.recipient']);
        });
    }

    public function counter(Offer $offer, User $actor, array $data): Offer
    {
        $result = DB::transaction(function () use ($offer, $actor, $data): ?Offer {
            $listing = CropListing::query()->lockForUpdate()->findOrFail($offer->crop_listing_id);
            $lockedOffer = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $this->assertParticipant($lockedOffer, $listing, $actor);

            if ($this->expiry->expireIfDueLocked($listing, $lockedOffer)) {
                return null;
            }

            abort_if($listing->is_hidden, 409, 'This listing is hidden from the marketplace.');
            abort_unless($lockedOffer->status === 'pending', 409, 'This offer is no longer pending.');
            $recipient = $this->assertCurrentRecipient($lockedOffer, $listing, $actor);
            $this->assertMinimumPrice($listing, (float) $data['price_per_quintal']);

            $previousRevision = $this->pendingRevision($lockedOffer);
            $previousRevision->update([
                'status' => 'countered',
                'responded_at' => now(),
            ]);

            $proposal = $this->proposal($listing, $data);
            $lockedOffer->update([
                ...$proposal,
                'pending_recipient_id' => $recipient->id,
                'expires_at' => now()->addDays(3),
            ]);
            $this->createRevision($lockedOffer, $actor, $recipient, $proposal);

            return $lockedOffer->fresh(['buyer', 'pendingRecipient', 'revisions.proposer', 'revisions.recipient']);
        });

        if (! $result) {
            throw ValidationException::withMessages([
                'offer' => 'This offer has expired and can no longer be changed.',
            ]);
        }

        return $result;
    }

    public function accept(Offer $offer, User $actor): Transaction
    {
        $result = DB::transaction(function () use ($offer, $actor): ?Transaction {
            $listing = CropListing::query()->lockForUpdate()->findOrFail($offer->crop_listing_id);
            $lockedOffer = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $this->assertParticipant($lockedOffer, $listing, $actor);

            if ($this->expiry->expireIfDueLocked($listing, $lockedOffer)) {
                return null;
            }

            abort_if($listing->is_hidden, 409, 'This listing is hidden from the marketplace.');
            abort_unless($lockedOffer->status === 'pending', 409, 'This offer is no longer pending.');
            abort_unless(
                \in_array($listing->status, ['listed', 'offers_received'], true),
                409,
                'This listing is no longer open.'
            );
            $this->assertCurrentRecipient($lockedOffer, $listing, $actor);
            $revision = $this->pendingRevision($lockedOffer);
            $this->assertMinimumPrice($listing, (float) $revision->price_per_quintal);
            $transaction = Transaction::query()->create([
                'crop_listing_id' => $listing->id,
                'offer_id' => $lockedOffer->id,
                'offer_revision_id' => $revision->id,
                'accepted_by_user_id' => $actor->id,
                'farmer_id' => $listing->farmer_id,
                'buyer_id' => $lockedOffer->buyer_id,
                'agreed_price_per_quintal' => $revision->price_per_quintal,
                'agreed_quantity' => $listing->quantity_quintal,
                'transport_cost' => $revision->transport_cost,
                'loading_cost' => $revision->loading_cost,
                'other_deductions' => $revision->other_cost,
                'final_amount' => $revision->net_amount,
                'status' => 'accepted',
            ]);
            $this->commissions->createForTransaction($transaction);
            $this->invoices->issueDealSummary($transaction);

            $revision->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
            $lockedOffer->update([
                'status' => 'accepted',
                'pending_recipient_id' => null,
            ]);
            $listing->update(['status' => 'accepted']);

            $otherOffers = Offer::query()
                ->where('crop_listing_id', $listing->id)
                ->whereKeyNot($lockedOffer->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($otherOffers as $otherOffer) {
                if ($this->expiry->expireIfDueLocked($listing, $otherOffer)) {
                    continue;
                }

                $otherOffer->update([
                    'status' => 'rejected',
                    'pending_recipient_id' => null,
                ]);
                $otherRevision = $otherOffer->revisions()
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->first();
                $otherRevision?->update([
                    'status' => 'rejected',
                    'responded_at' => now(),
                ]);
            }

            return $transaction;
        });

        if (! $result) {
            throw ValidationException::withMessages([
                'offer' => 'This offer has expired and can no longer be accepted.',
            ]);
        }

        return $result;
    }

    public function reject(Offer $offer, User $actor): void
    {
        $expired = DB::transaction(function () use ($offer, $actor): bool {
            $listing = CropListing::query()->lockForUpdate()->findOrFail($offer->crop_listing_id);
            $lockedOffer = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $this->assertParticipant($lockedOffer, $listing, $actor);

            if ($this->expiry->expireIfDueLocked($listing, $lockedOffer)) {
                return true;
            }

            abort_unless($lockedOffer->status === 'pending', 409, 'This offer is no longer pending.');
            $this->assertCurrentRecipient($lockedOffer, $listing, $actor);

            $revision = $this->pendingRevision($lockedOffer);
            $revision->update([
                'status' => 'rejected',
                'responded_at' => now(),
            ]);
            $lockedOffer->update([
                'status' => 'rejected',
                'pending_recipient_id' => null,
            ]);

            if ($listing->status === 'offers_received'
                && ! $listing->offers()->where('status', 'pending')->exists()) {
                $listing->update(['status' => 'listed']);
            }

            return false;
        });

        if ($expired) {
            throw ValidationException::withMessages([
                'offer' => 'This offer has expired and can no longer be declined.',
            ]);
        }
    }

    private function pendingRevision(Offer $offer): OfferRevision
    {
        return $offer->revisions()
            ->where('status', 'pending')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertCurrentRecipient(Offer $offer, CropListing $listing, User $actor): User
    {
        $this->assertParticipant($offer, $listing, $actor);
        abort_unless($offer->pending_recipient_id === $actor->id, 409, 'It is not your turn to respond to this offer.');

        $revision = $this->pendingRevision($offer);
        abort_unless($revision->recipient_id === $actor->id, 409, 'The current offer revision is no longer awaiting your response.');

        return $actor->id === $listing->farmer_id
            ? User::query()->findOrFail($offer->buyer_id)
            : User::query()->findOrFail($listing->farmer_id);
    }

    private function assertParticipant(Offer $offer, CropListing $listing, User $actor): void
    {
        abort_unless(
            ($actor->role === 'farmer' && $actor->id === $listing->farmer_id)
                || ($actor->role === 'buyer' && $actor->id === $offer->buyer_id),
            403
        );
    }

    private function assertMinimumPrice(CropListing $listing, float $price): void
    {
        if ($listing->floor_price_per_quintal !== null && $price < (float) $listing->floor_price_per_quintal) {
            throw ValidationException::withMessages([
                'price_per_quintal' => 'The bid is below the official mandi floor of ₹'
                    .number_format((float) $listing->floor_price_per_quintal, 2)
                    .' per quintal.',
            ]);
        }
    }

    private function proposal(CropListing $listing, array $data): array
    {
        $transport = (float) ($data['transport_cost'] ?? 0);
        $loading = (float) ($data['loading_cost'] ?? 0);
        $other = (float) ($data['other_cost'] ?? 0);

        return [
            'price_per_quintal' => $data['price_per_quintal'],
            'transport_cost' => $transport,
            'loading_cost' => $loading,
            'other_cost' => $other,
            'net_amount' => Offer::calculateNet(
                (float) $listing->quantity_quintal,
                (float) $data['price_per_quintal'],
                $transport,
                $loading,
                $other,
            ),
            'message' => $data['message'] ?? null,
        ];
    }

    private function createRevision(Offer $offer, User $proposer, User $recipient, array $proposal): void
    {
        $offer->revisions()->create([
            'revision_number' => ((int) $offer->revisions()->max('revision_number')) + 1,
            'proposer_id' => $proposer->id,
            'recipient_id' => $recipient->id,
            ...$proposal,
            'status' => 'pending',
        ]);
    }
}
