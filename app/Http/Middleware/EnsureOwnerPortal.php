<?php

namespace App\Http\Middleware;

use App\Models\ManagedLandlord;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** /owner/* — a property owner who accepted an agent's invitation (linked to an owner record). */
class EnsureOwnerPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->hasRole('owner') && ManagedLandlord::where('user_id', $user->id)->exists(), 403, 'This page is for property owners.');

        return $next($request);
    }
}
