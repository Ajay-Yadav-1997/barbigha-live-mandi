<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $isActive = $user
            ? User::query()->whereKey($user->getAuthIdentifier())->value('is_active')
            : false;

        abort_unless((bool) $isActive, 403, 'This account has been suspended.');

        return $next($request);
    }
}
