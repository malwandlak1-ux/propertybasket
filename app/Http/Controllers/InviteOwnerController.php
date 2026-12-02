<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AgencyAgent;
use App\Models\Invitation;
use App\Models\ListingMandate;
use App\Models\ManagedLandlord;
use App\Notifications\UserInvited;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * POST /owners/{managedLandlord}/invite — the owner's agent (an agent with a
 * mandate from this owner) or the agency admin invites the property owner to
 * the Owner portal. The owner has no access until they accept.
 */
class InviteOwnerController extends Controller
{
    public function __invoke(Request $request, ManagedLandlord $managedLandlord): RedirectResponse
    {
        $user = $request->user();
        $agency = Agency::find($managedLandlord->agency_id);
        $isAdmin = $agency && ((int) $agency->user_id === (int) $user->id
            || ($user->hasRole('agency_admin') && AgencyAgent::where('agency_id', $agency->id)->where('user_id', $user->id)->exists()));
        $isTheirAgent = AgencyAgent::where('agency_id', $managedLandlord->agency_id)->where('user_id', $user->id)->where('status', 'active')->exists()
            && (ListingMandate::where('managed_landlord_id', $managedLandlord->id)
                    ->where(fn ($q) => $q->where('captured_by', $user->id)->orWhereHas('listing', fn ($l) => $l->where('agent_id', $user->id)))->exists()
                || \App\Models\Listing::where('managed_landlord_id', $managedLandlord->id)->where('agent_id', $user->id)->exists());
        abort_unless($isAdmin || $isTheirAgent, 404);

        if ($managedLandlord->user_id) {
            return back()->with('error', "{$managedLandlord->name} already has portal access.");
        }
        $email = mb_strtolower(trim((string) ($request->input('email') ?: $managedLandlord->email)));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', "Add an email address for {$managedLandlord->name} first.");
        }
        if ($email !== $managedLandlord->email) {
            $managedLandlord->forceFill(['email' => $email])->save();
        }

        Invitation::where('invitable_type', ManagedLandlord::class)->where('invitable_id', $managedLandlord->id)->whereNull('accepted_at')->delete();
        $invitation = Invitation::create([
            'email' => $email, 'role' => 'owner', 'invited_by' => $user->id, 'token' => (string) Str::uuid(),
            'invitable_type' => ManagedLandlord::class, 'invitable_id' => $managedLandlord->id, 'expires_at' => now()->addDays(7),
        ]);
        Notification::route('mail', $email)->notify(new UserInvited($invitation));
        $managedLandlord->forceFill(['invited_at' => now()])->save();

        return back()->with('success', "Invitation sent to {$managedLandlord->name} ({$email}). The link is valid for 7 days.");
    }
}
