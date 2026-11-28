<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($credentials['login']);
        $identityField = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        if ($identityField === 'phone') {
            $identifier = preg_replace('/\D+/', '', $identifier);
        }

        if (! $identifier || ! Auth::attempt([
            $identityField => $identifier,
            'password' => $credentials['password'],
            'is_active' => true,
        ], $request->boolean('remember'))) {
            return back()
                ->withErrors(['login' => 'फ़ोन नंबर/ईमेल या पासवर्ड सही नहीं है।'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        $destination = Auth::user()->role === 'admin'
            ? route('admin.dashboard')
            : route('dashboard');

        return redirect()->intended($destination);
    }

    public function showRegistration(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'digits_between:10,15', 'unique:users,phone'],
            'role' => ['required', Rule::in(['farmer', 'buyer', 'delivery_partner'])],
            'village' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'vehicle_type' => ['required_if:role,delivery_partner', 'nullable', 'string', 'max:100'],
            'vehicle_registration' => [
                'required_if:role,delivery_partner',
                'nullable',
                'string',
                'max:30',
                'unique:users,vehicle_registration',
            ],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'],
            'role' => $data['role'],
            'village' => $data['village'] ?? null,
            'district' => ($data['district'] ?? null) ?: 'Sheikhpura',
            'vehicle_type' => $data['vehicle_type'] ?? null,
            'vehicle_registration' => $data['vehicle_registration'] ?? null,
            'password' => $data['password'],
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
