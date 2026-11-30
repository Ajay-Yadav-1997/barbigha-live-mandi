<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class MobileAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        return $this->authenticate($request, false);
    }

    public function deliveryLogin(Request $request): JsonResponse
    {
        return $this->authenticate($request, true);
    }

    private function authenticate(Request $request, bool $deliveryOnly): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $identifier = trim($data['login']);
        if (! filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $identifier = preg_replace('/\D+/', '', $identifier);
        }

        $user = User::query()
            ->where('phone', $identifier)
            ->orWhere('email', $identifier)
            ->first();

        if (! $user
            || ! \in_array($user->role, ['farmer', 'buyer', 'delivery_partner'], true)
            || ! $user->is_active
            || ($deliveryOnly && $user->role !== 'delivery_partner')
            || ($user->role === 'delivery_partner' && ! $user->is_verified)
            || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials or account not approved.'], 401);
        }

        $token = $user->createToken(
            'bihar-local-live-mandi-mobile-app',
            ['delivery:track'],
            now()->addDays(30)
        )->plainTextToken;
        $profile = [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'role' => $user->role,
        ];

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token,
            $user->role === 'delivery_partner' ? 'driver' : 'user' => [
                ...$profile,
                'vehicle_type' => $user->vehicle_type,
                'vehicle_registration' => $user->vehicle_registration,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()->currentAccessToken();
        abort_unless($accessToken instanceof PersonalAccessToken, 401, 'A mobile access token is required.');
        $accessToken->delete();

        return response()->json(['message' => 'Signed out.']);
    }
}
