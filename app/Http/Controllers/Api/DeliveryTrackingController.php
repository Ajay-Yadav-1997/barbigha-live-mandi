<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryLocation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryTrackingController extends Controller
{
    public function assigned(Request $request): JsonResponse
    {
        $driver = $request->user();
        abort_unless($driver->role === 'delivery_partner' && $driver->is_verified && $driver->is_active, 403);

        $transactions = Transaction::query()
            ->with(['listing:id,crop_name,village,district', 'farmer:id,name,phone', 'buyer:id,name,phone'])
            ->where('delivery_partner_id', $driver->id)
            ->whereIn('delivery_status', ['agreed', 'picked_up'])
            ->latest()
            ->get();

        $deliveries = [];
        foreach ($transactions as $transaction) {
            $deliveries[] = [
                'id' => $transaction->id,
                'deal_code' => $transaction->deal_code,
                'status' => $transaction->delivery_status,
                'crop' => $transaction->listing->crop_name,
                'quantity_quintal' => $transaction->agreed_quantity,
                'pickup' => [
                    'village' => $transaction->listing->village,
                    'district' => $transaction->listing->district,
                ],
                'destination' => $transaction->delivery_destination,
                'delivery_fee' => $transaction->delivery_fee,
                'farmer' => [
                    'id' => $transaction->farmer->id,
                    'name' => $transaction->farmer->name,
                    'phone' => $transaction->farmer->phone,
                ],
                'buyer' => [
                    'id' => $transaction->buyer->id,
                    'name' => $transaction->buyer->name,
                    'phone' => $transaction->buyer->phone,
                ],
            ];
        }

        return response()->json(['deliveries' => $deliveries]);
    }

    public function start(Request $request, Transaction $transaction): JsonResponse
    {
        $data = $this->validatedLocation($request, true);
        $driver = $request->user();

        DB::transaction(function () use ($data, $driver, $transaction): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $this->authorizeDriver($lockedTransaction, $driver);
            $this->ensureActiveDelivery($lockedTransaction);

            if ($lockedTransaction->delivery_tracking_started_at === null
                || $lockedTransaction->delivery_tracking_stopped_at !== null) {
                $lockedTransaction->update([
                    'delivery_tracking_consent_at' => now(),
                    'delivery_tracking_started_at' => now(),
                    'delivery_tracking_stopped_at' => null,
                ]);
            }

            $this->saveLocation($lockedTransaction, $driver, $data);
        });

        return response()->json([
            'message' => 'Location sharing is active for this delivery.',
            'tracking_started_at' => $transaction->fresh()->delivery_tracking_started_at,
        ], 201);
    }

    public function updateLocation(Request $request, Transaction $transaction): JsonResponse
    {
        $data = $this->validatedLocation($request);
        $driver = $request->user();

        $location = DB::transaction(function () use ($data, $driver, $transaction): DeliveryLocation {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $this->authorizeDriver($lockedTransaction, $driver);
            $this->ensureActiveDelivery($lockedTransaction);
            abort_unless(
                $lockedTransaction->delivery_tracking_consent_at !== null
                    && $lockedTransaction->delivery_tracking_started_at !== null
                    && $lockedTransaction->delivery_tracking_stopped_at === null,
                409,
                'Start location sharing with consent before sending location updates.'
            );

            return $this->saveLocation($lockedTransaction, $driver, $data);
        });

        return response()->json([
            'recorded_at' => $location->recorded_at,
        ], 201);
    }

    public function stop(Request $request, Transaction $transaction): JsonResponse
    {
        $driver = $request->user();
        DB::transaction(function () use ($driver, $transaction): void {
            $lockedTransaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $this->authorizeDriver($lockedTransaction, $driver);

            abort_unless(
                $lockedTransaction->delivery_tracking_started_at !== null,
                409,
                'Location sharing has not started.'
            );

            if (! $lockedTransaction->delivery_tracking_stopped_at) {
                $lockedTransaction->update(['delivery_tracking_stopped_at' => now()]);
            }
        });

        return response()->json(['message' => 'Location sharing stopped.']);
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        $isFarmer = $user->role === 'farmer' && $transaction->farmer_id === $user->id;
        $isBuyer = $user->role === 'buyer' && $transaction->buyer_id === $user->id;
        $isAssignedDriver = $user->role === 'delivery_partner'
            && $user->is_verified
            && $user->is_active
            && $transaction->delivery_partner_id === $user->id;
        abort_unless($isFarmer || $isBuyer || $isAssignedDriver, 403);

        $locations = DeliveryLocation::query()
            ->where('transaction_id', $transaction->id)
            ->orderByDesc('recorded_at')
            ->limit(100)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (DeliveryLocation $location): array => [
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'accuracy_m' => $location->accuracy_m,
                'recorded_at' => $location->recorded_at,
            ]);

        return response()->json([
            'tracking_active' => $transaction->delivery_tracking_started_at !== null
                && $transaction->delivery_tracking_stopped_at === null
                && \in_array($transaction->delivery_status, ['agreed', 'picked_up'], true),
            'last_location_at' => $locations->last()['recorded_at'] ?? null,
            'locations' => $locations,
        ]);
    }

    private function validatedLocation(Request $request, bool $requireConsent = false): array
    {
        return $request->validate([
            'consent' => [$requireConsent ? 'required' : 'sometimes', 'accepted'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'between:0,500'],
        ]);
    }

    private function authorizeDriver(Transaction $transaction, User $driver): void
    {
        abort_unless(
            $driver->role === 'delivery_partner'
                && $driver->is_verified
                && $driver->is_active
                && $transaction->delivery_partner_id === $driver->id,
            403
        );
    }

    private function ensureActiveDelivery(Transaction $transaction): void
    {
        abort_unless(\in_array($transaction->delivery_status, ['agreed', 'picked_up'], true), 409, 'This delivery is not active.');
    }

    private function saveLocation(Transaction $transaction, User $driver, array $data): DeliveryLocation
    {
        return DeliveryLocation::create([
            'transaction_id' => $transaction->id,
            'delivery_partner_id' => $driver->id,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy_m' => $data['accuracy_m'] ?? null,
            'recorded_at' => now(),
        ]);
    }
}
