<?php

namespace App\Http\Middleware;

use App\Models\Agency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only agency admins reach /agency/*: the agency's owner, or a user with the
 * agency_admin role. Agents linked to an agency used to get through because
 * ResolvesAgency also matches an agency's agents — so an agent could run
 * payouts, set commission splits or delete agents by posting to agency URLs.
 */
class EnsureAgencyAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $ok = $user && ($user->hasRole('agency_admin') || Agency::where('user_id', $user->id)->exists());

        abort_unless($ok, 403, 'Only agency admins can do that.');

        return $next($request);
    }
}
