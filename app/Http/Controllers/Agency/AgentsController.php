<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Agency\Concerns\ResolvesAgency;
use App\Http\Controllers\Controller;
use App\Models\AgencyAgent;
use App\Models\Commission;
use App\Models\Invitation;
use App\Models\Listing;
use App\Notifications\UserInvited;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AgentsController extends Controller
{
    use ResolvesAgency;

    public function index(Request $request): Response
    {
        $agency = $this->resolveAgency($request);
        $now = CarbonImmutable::now();
        $monthStart = $now->startOfMonth();

        $pivots = AgencyAgent::query()
            ->where('agency_id', $agency->id)
            ->with('user:id,name,email,phone,paystack_recipient_code,status')
            ->get();

        $listingCounts = Listing::query()
            ->where('owner_type', \App\Models\Agency::class)
            ->where('owner_id', $agency->id)
            ->selectRaw('agent_id, COUNT(*) as total')
            ->groupBy('agent_id')
            ->pluck('total', 'agent_id');

        $mtdCommissions = Commission::query()
            ->where('agency_id', $agency->id)
            ->whereDate('created_at', '>=', $monthStart)
            ->selectRaw('agent_id, COUNT(*) as deals, SUM(agent_amount) as commission')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        $rows = $pivots->map(function (AgencyAgent $p) use ($listingCounts, $mtdCommissions, $agency) {
            $stats = $mtdCommissions->get($p->user_id);
            $ffcStatus = $this->ffcStatus($p->ffc_expires_at);
            $paystackStatus = match (true) {
                ! $p->user || $p->status === 'pending' => 'pending',
                $p->user->paystack_recipient_code => 'linked',
                default => 'missing',
            };

            return [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'name' => $p->user?->name ?? '—',
                'email' => $p->user?->email,
                'initials' => $this->initials($p->user?->name ?? '?'),
                'status' => $p->status,
                'area_speciality' => $p->area_speciality ?? [],
                'property_type_speciality' => $p->property_type_speciality ?? [],
                'commission_split_percent' => (float) $p->commission_split_percent,
                'listings' => (int) ($listingCounts[$p->user_id] ?? 0),
                'mtd_deals' => $stats ? (int) $stats->deals : 0,
                'mtd_commission' => $stats ? (float) $stats->commission : 0.0,
                'ffc' => [
                    'status' => $ffcStatus['status'],
                    'expires_at' => $p->ffc_expires_at?->toDateString(),
                    'days_left' => $ffcStatus['days_left'],
                ],
                'paystack' => $paystackStatus,
                // The owner's own agent row can't be deleted from here.
                'can_remove' => (int) $p->user_id !== (int) $agency->user_id,
                'workload' => \App\Services\Agency\RemoveAgent::workload($agency, (int) $p->user_id),
            ];
        })->values();

        $leaderboard = $rows
            ->sortByDesc('mtd_commission')
            ->take(3)
            ->values()
            ->all();

        $pendingInvites = Invitation::where('invited_by', $agency->user_id)
            ->where('role', 'agent')
            ->whereNull('accepted_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('created_at')
            ->get(['id', 'email', 'expires_at', 'created_at']);

        return Inertia::render('Agency/Agents', [
            'agency' => [
                'id' => $agency->id,
                'name' => $agency->name,
            ],
            'agents' => $rows,
            'leaderboard' => $leaderboard,
            'pending_invites' => $pendingInvites,
            'totals' => [
                'agents' => $rows->count(),
                'active' => $rows->where('status', 'active')->count(),
                'pending' => $rows->where('status', 'pending')->count(),
            ],
        ]);
    }

    /**
     * DELETE /agency/agents/{agencyAgent} — remove an agent from the agency
     * (their live work goes to `transfer_to`, or is left unassigned).
     */
    public function destroy(Request $request, AgencyAgent $agencyAgent, \App\Services\Agency\RemoveAgent $remover): RedirectResponse
    {
        $agency = $this->resolveAgency($request);
        abort_unless((int) $agencyAgent->agency_id === (int) $agency->id, 404);
        if ((int) $agencyAgent->user_id === (int) $agency->user_id) {
            return back()->with('error', 'The agency owner can’t be deleted as an agent.');
        }

        $data = $request->validate([
            'transfer_to' => ['nullable', 'integer', Rule::exists('agency_agents', 'user_id')
                ->where('agency_id', $agency->id)->where('status', 'active')],
        ]);
        $to = isset($data['transfer_to']) && (int) $data['transfer_to'] !== (int) $agencyAgent->user_id ? (int) $data['transfer_to'] : null;
        $name = $agencyAgent->user?->name ?? 'The agent';

        $result = $remover->remove($agency, $agencyAgent, $to);

        $toName = $to ? \App\Models\User::find($to)?->name : null;
        $moved = $result['moved'];
        $what = array_filter([
            $moved['listings'] ? "{$moved['listings']} listing" . ($moved['listings'] === 1 ? '' : 's') : null,
            $moved['leads'] ? "{$moved['leads']} open lead" . ($moved['leads'] === 1 ? '' : 's') : null,
            $moved['leases'] ? "{$moved['leases']} lease" . ($moved['leases'] === 1 ? '' : 's') : null,
            $moved['farming'] ? "{$moved['farming']} farming contact" . ($moved['farming'] === 1 ? '' : 's') : null,
        ]);

        return back()->with('success', "{$name} was " . ($result['account_closed'] ? 'deleted and can no longer sign in' : 'removed from the agency')
            . ($what ? '. ' . ucfirst(implode(', ', $what)) . ($toName ? " moved to {$toName}." : ' left unassigned.') : '.'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $agency = $this->resolveAgency($request);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:180'],
            'commission_split_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'area_speciality' => ['nullable', 'string', 'max:200'],
        ]);

        // Allow re-invite for soft-deleted users (admin deleted then agency
        // re-invites). Block only if an active/non-deleted user already exists.
        $existingUser = \App\Models\User::withTrashed()
            ->where('email', $data['email'])
            ->first();

        if ($existingUser && ! $existingUser->trashed()) {
            return back()->withErrors([
                'email' => 'A user with this email already exists.',
            ])->withInput();
        }

        // Expire any previous pending invitation for this email
        Invitation::where('email', $data['email'])
            ->where('role', 'agent')
            ->whereNull('accepted_at')
            ->update(['expires_at' => now()]);

        $token = (string) Str::uuid();

        $invitation = Invitation::create([
            'email' => $data['email'],
            'role' => 'agent',
            'invited_by' => $request->user()->id,
            'invitable_type' => \App\Models\Agency::class,
            'invitable_id' => $agency->id,
            'token' => $token,
            'expires_at' => now()->addDays(14),
        ]);

        Notification::route('mail', $data['email'])->notify(new UserInvited($invitation));

        return redirect()
            ->route('agency.agents.index')
            ->with('success', 'Invitation sent to '.$data['email'].'. Link expires in 14 days.');
    }

    private function initials(string $name): string
    {
        return collect(explode(' ', $name))
            ->take(2)
            ->map(fn ($w) => mb_substr($w, 0, 1))
            ->implode('');
    }

    private function ffcStatus(?\Illuminate\Support\Carbon $expiresAt): array
    {
        if (! $expiresAt) {
            return ['status' => 'pending', 'days_left' => null];
        }
        $days = (int) now()->startOfDay()->diffInDays($expiresAt->startOfDay(), false);
        if ($days < 0) return ['status' => 'expired', 'days_left' => $days];
        if ($days < 60) return ['status' => 'expiring', 'days_left' => $days];

        return ['status' => 'valid', 'days_left' => $days];
    }
}
