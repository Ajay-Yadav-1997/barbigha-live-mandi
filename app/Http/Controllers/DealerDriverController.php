<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DealerDriverController extends Controller
{
    public function index(): View
    {
        $dealer = Auth::user();
        abort_unless($dealer->role === 'buyer', 403);

        $drivers = $dealer->managedDeliveryDrivers()
            ->where('users.role', 'delivery_partner')
            ->orderBy('users.name')
            ->get();

        return view('market.driver-roster', compact('drivers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $dealer = $request->user();
        abort_unless($dealer->role === 'buyer', 403);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
        ]);
        $phone = preg_replace('/\D+/', '', $data['phone']);

        $driver = User::query()
            ->where('phone', $phone)
            ->where('role', 'delivery_partner')
            ->where('is_verified', true)
            ->where('is_active', true)
            ->first();

        if (! $driver) {
            throw ValidationException::withMessages([
                'phone' => 'No active, admin-approved driver account was found for this phone. Ask the driver to register and get approved first.',
            ]);
        }

        if ($dealer->managedDeliveryDrivers()->whereKey($driver->id)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'This driver is already in your roster.',
            ]);
        }

        $dealer->managedDeliveryDrivers()->attach($driver->id);

        return redirect()->route('driver-roster.index')
            ->with('status', 'Driver added to your roster.');
    }

    public function destroy(Request $request, User $driver): RedirectResponse
    {
        $dealer = $request->user();
        abort_unless($dealer->role === 'buyer', 403);

        $removed = $dealer->managedDeliveryDrivers()
            ->whereKey($driver->id)
            ->detach();

        abort_unless($removed > 0, 404);

        return redirect()->route('driver-roster.index')
            ->with('status', 'Driver removed from your roster. Existing deliveries remain assigned.');
    }
}
