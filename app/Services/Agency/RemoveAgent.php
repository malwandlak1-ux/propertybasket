<?php

namespace App\Services\Agency;

use App\Models\Agency;
use App\Models\AgencyAgent;
use App\Models\Inquiry;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\PushSubscription;
use App\Models\PushToken;
use App\Models\RentalApplication;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agency → Agents → ⋯ → Delete agent.
 *
 * Their live work moves to another agent (or is left unassigned), their
 * history (commissions, payouts, closed deals) stays under their name, and
 * they leave the agency. If they belong to no other agency and are only an
 * agent, their account is closed too: soft-deleted (never hard-deleted —
 * commissions, farming and WhatsApp rows cascade on a real delete), signed
 * out everywhere, and the email freed so they can be invited again later.
 */
class RemoveAgent
{
    public function __construct(private WhatsAppService $wa) {}

    /** What would move, for the confirmation dialog. */
    public static function workload(Agency $agency, int $userId): array
    {
        $listingIds = Listing::forAgency($agency)->pluck('id');

        return [
            'listings'     => Listing::forAgency($agency)->where('agent_id', $userId)->whereIn('status', ['draft', 'available'])->count(),
            'open_leads'   => self::openLeads($listingIds, $userId)->count(),
            'leases'       => Lease::whereIn('listing_id', $listingIds)->where('agent_id', $userId)->whereIn('status', ['pending', 'active'])->count(),
            'farming'      => DB::table('crm_prospects')->where('agency_id', $agency->id)->where('agent_id', $userId)->count(),
        ];
    }

    /**
     * @return array{account_closed: bool, moved: array<string, int>}
     */
    public function remove(Agency $agency, AgencyAgent $pivot, ?int $transferTo): array
    {
        $user = $pivot->user;
        $userId = (int) $pivot->user_id;
        $to = $transferTo ?: null;

        return DB::transaction(function () use ($agency, $pivot, $user, $userId, $to) {
            $listingIds = Listing::forAgency($agency)->pluck('id');
            $moved = [];

            // Live work → the chosen agent (or unassigned). Sold / closed history keeps their name.
            $moved['listings'] = Listing::forAgency($agency)->where('agent_id', $userId)
                ->whereIn('status', ['draft', 'available', 'leased'])->update(['agent_id' => $to]);
            $moved['leads'] = self::openLeads($listingIds, $userId)->update(['assigned_to' => $to]);
            $moved['leases'] = Lease::whereIn('listing_id', $listingIds)->where('agent_id', $userId)
                ->whereIn('status', ['pending', 'active'])->update(['agent_id' => $to]);
            $moved['applications'] = RentalApplication::whereIn('listing_id', $listingIds)->where('agent_id', $userId)
                ->whereIn('status', ['invited', 'in_progress', 'submitted', 'reviewing'])->update(['agent_id' => $to]);

            // Farming (schemes → owners → contact log; regions and suburbs are shared per agency)
            // only moves to a person: it has no "unassigned".
            $moved['farming'] = 0;
            if ($to) {
                foreach (['crm_schemes', 'crm_prospects', 'crm_activities'] as $table) {
                    $n = DB::table($table)->where('agency_id', $agency->id)->where('agent_id', $userId)->update(['agent_id' => $to]);
                    if ($table === 'crm_prospects') {
                        $moved['farming'] = $n;
                    }
                }
            }

            // Their WhatsApp number is theirs: retire it here (chats kept as history, campaigns paused).
            WhatsAppAccount::where('agent_id', $userId)->where('agency_id', $agency->id)->where('status', '!=', 'archived')
                ->get()->each(fn (WhatsAppAccount $a) => $this->wa->archive($a));

            $pivot->delete();

            $closed = false;
            if ($user && ! AgencyAgent::where('user_id', $userId)->exists() && $this->onlyAnAgent($user)) {
                $user->tokens()->delete();                               // mobile app sign-ins
                PushSubscription::where('user_id', $userId)->delete();   // browser alerts
                PushToken::where('user_id', $userId)->delete();          // phone alerts
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $userId)->delete(); // signed out on the web
                }
                $user->forceFill([
                    'status' => 'suspended',
                    // Free the address so the person can be invited again later; the name stays on history.
                    'email'  => "deleted-{$userId}-" . now()->timestamp . '@deleted.invalid',
                    'remember_token' => null,
                ])->save();
                $user->delete(); // soft delete: can't sign in, history intact
                $closed = true;
            }

            return ['account_closed' => $closed, 'moved' => $moved];
        });
    }

    private static function openLeads($listingIds, int $userId)
    {
        return Inquiry::where('assigned_to', $userId)->whereNotIn('status', ['closed', 'lost'])
            ->where(fn ($q) => $q->whereIn('listing_id', $listingIds)->orWhereNull('listing_id'));
    }

    private function onlyAnAgent(User $user): bool
    {
        $roles = $user->getRoleNames()->all();

        return $roles === [] || $roles === ['agent'];
    }
}
