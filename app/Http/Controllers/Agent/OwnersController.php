<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Agent\Concerns\ResolvesAgent;
use App\Http\Controllers\Controller;
use App\Models\ListingMandate;
use App\Models\ManagedLandlord;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agent → Property Owners: the owners of the agent's listings and the
 * mandates they signed (no commission split — only the agency sets that).
 */
class OwnersController extends Controller
{
    use ResolvesAgent;

    public function index(Request $request): Response
    {
        $pivot = $this->resolveAgentRecord($request);
        $me = $request->user()->id;

        $mandates = ListingMandate::where('agency_id', $pivot->agency_id)
            ->where(fn ($q) => $q->where('captured_by', $me)->orWhereHas('listing', fn ($l) => $l->where('agent_id', $me)))
            ->with(['listing:id,title,listing_type,agent_id,status', 'capturedBy:id,name'])
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')->orderBy('expires_on')
            ->get();

        $listingOwnerIds = \App\Models\Listing::where('agent_id', $me)->where('owner_type', \App\Models\Agency::class)
            ->where('owner_id', $pivot->agency_id)->whereNotNull('managed_landlord_id')->pluck('managed_landlord_id');
        $owners = ManagedLandlord::where('agency_id', $pivot->agency_id)
            ->whereIn('id', $mandates->pluck('managed_landlord_id')->merge($listingOwnerIds)->unique())->orderBy('name')->get()
            ->map(fn (ManagedLandlord $o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'email'    => $o->email,
                'phone'    => $o->phone,
                'portal'   => $o->user_id ? 'active' : ($o->invited_at ? 'invited' : 'none'),
                'mandates' => $mandates->where('managed_landlord_id', $o->id)->map(fn (ListingMandate $m) => $m->toRow())->values(),
            ])->values();

        $rows = $mandates->map(fn (ListingMandate $m) => $m->toRow());

        return Inertia::render('Agent/Owners', [
            'agency'        => ['id' => $pivot->agency->id, 'name' => $pivot->agency->name],
            'owners'        => $owners,
            'mandate_types' => ListingMandate::TYPES,
            'mandate_kinds' => ListingMandate::KINDS,
            'counts'        => [
                'owners'      => $owners->count(),
                'expiring'    => $rows->where('status', 'expiring')->count(),
                'expired'     => $rows->where('status', 'expired')->count(),
                'no_document' => $rows->where('has_document', false)->count(),
            ],
        ]);
    }
}
