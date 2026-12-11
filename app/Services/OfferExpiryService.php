<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\Offer;
use Illuminate\Support\Facades\DB;

class OfferExpiryService
{
    public function expireDue(): int
    {
        $now = now();
        $legacyCutoff = $now->copy()->subDays(3);
        $candidates = Offer::query()
            ->where('status', 'pending')
            ->where(function ($query) use ($now, $legacyCutoff): void {
                $query->where('expires_at', '<=', $now)
                    ->orWhere(function ($query) use ($legacyCutoff): void {
                        $query->whereNull('expires_at')
                            ->where('created_at', '<=', $legacyCutoff);
                    });
            })
            ->get(['id', 'crop_listing_id']);

        $expiredCount = 0;

        foreach ($candidates as $candidate) {
            $expired = DB::transaction(function () use ($candidate): bool {
                $listing = CropListing::query()
                    ->lockForUpdate()
                    ->find($candidate->crop_listing_id);
                $offer = Offer::query()->lockForUpdate()->find($candidate->id);

                if (! $listing || ! $offer) {
                    return false;
                }

                return $this->expireIfDueLocked($listing, $offer);
            });

            if ($expired) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }

    public function expireIfDueLocked(CropListing $listing, Offer $offer): bool
    {
        if ($offer->status !== 'pending') {
            return false;
        }

        $deadline = $offer->expires_at ?? $offer->created_at?->copy()->addDays(3);

        if (! $deadline || $deadline->isFuture()) {
            return false;
        }

        $offer->update([
            'status' => 'expired',
            'pending_recipient_id' => null,
        ]);
        $offer->revisions()
            ->where('status', 'pending')
            ->lockForUpdate()
            ->first()
            ?->update([
                'status' => 'expired',
                'responded_at' => now(),
            ]);

        if ($listing->status === 'offers_received'
            && ! $listing->offers()->where('status', 'pending')->exists()) {
            $listing->update(['status' => 'listed']);
        }

        return true;
    }
}
