<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\Inquiry;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\ListingMandate;
use App\Models\MaintenanceQuote;
use App\Models\MaintenanceRequest;
use App\Models\ManagedLandlord;
use App\Models\OwnerExpense;
use App\Models\RentPayment;
use App\Models\User;
use App\Notifications\OwnerPortalNotice;
use App\Services\Owner\OwnerApprovals;
use App\Services\Owner\OwnerPortal;
use App\Services\PdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Property Owner portal (/owner): owners invited by their agent see their
 * properties, leases, income (gross rent with deductions), capture their own
 * expenses, approve maintenance quotes the agency forwards, keep their banking
 * details, and read the signed mandate and other documents.
 */
class OwnerPortalController extends Controller
{
    private const DISK = 'local'; // private

    public function __construct(private OwnerPortal $portal) {}

    // ── Dashboard ───────────────────────────────────────────────────────

    public function overview(Request $request, OwnerApprovals $approvals): Response
    {
        $user = $request->user();
        $year = $this->portal->year($user, (int) now()->year);
        $thisMonth = collect($year['months'])->last() ?? ['gross' => 0, 'net' => 0];
        $listings = $this->listings($user);

        return Inertia::render('Owner/Overview', [
            'owner'     => $this->ownerHeader($user),
            'ytd'       => $year['ytd'],
            'this_month'=> $thisMonth,
            'trend'     => array_map(fn ($m) => ['label' => $m['label'], 'gross' => $m['gross'], 'net' => $m['net']], $year['months']),
            'properties'=> $listings->map(fn ($l) => $this->propertyCard($l))->values(),
            'approvals' => $this->pendingQuotes($user)->count(),
            'mandates'  => $this->mandates($user)->map->toRow()->values(),
            'bank'      => $this->bankSummary($user),
        ]);
    }

    // ── Properties ──────────────────────────────────────────────────────

    public function properties(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Owner/Properties', [
            'owner'      => $this->ownerHeader($user),
            'properties' => $this->listings($user)->map(fn ($l) => $this->propertyDetail($l))->values(),
        ]);
    }

    // ── Income & expenses ───────────────────────────────────────────────

    public function finance(Request $request): Response
    {
        $user = $request->user();
        $year = max(2020, min((int) now()->year, (int) $request->query('year', now()->year)));
        $listingId = $request->integer('property') ?: null;
        if ($listingId) {
            $this->portal->listing($user, $listingId); // 404 if not theirs
        }

        $expenses = OwnerExpense::whereIn('managed_landlord_id', $this->portal->ownerIds($user))->with('listing:id,title')
            ->latest('incurred_on')->limit(200)->get()->map(fn (OwnerExpense $e) => [
                'id' => $e->id, 'date' => $e->incurred_on->toDateString(), 'date_label' => $e->incurred_on->format('d M Y'),
                'category' => $e->category, 'category_label' => OwnerExpense::CATEGORIES[$e->category] ?? $e->category,
                'description' => $e->description, 'property' => $e->listing?->title, 'amount' => (float) $e->amount,
                'receipt_url' => $e->receipt_path ? "/owner/expenses/{$e->id}/receipt" : null,
            ]);

        return Inertia::render('Owner/Finance', [
            'owner'      => $this->ownerHeader($user),
            'statement'  => $this->portal->year($user, $year, $listingId),
            'years'      => range((int) now()->year, max(2020, (int) now()->year - 4)),
            'filters'    => ['year' => $year, 'property' => $listingId],
            'properties' => $this->listings($user)->map(fn ($l) => ['id' => $l->id, 'title' => $l->title])->values(),
            'expenses'   => $expenses,
            'categories' => OwnerExpense::CATEGORIES,
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'category'    => ['required', Rule::in(array_keys(OwnerExpense::CATEGORIES))],
            'listing_id'  => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:200'],
            'amount'      => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'incurred_on' => ['required', 'date', 'before_or_equal:today'],
            'receipt'     => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $listing = ! empty($data['listing_id']) ? $this->portal->listing($user, (int) $data['listing_id']) : $this->listings($user)->first();
        $ownerId = $listing?->managed_landlord_id ?? $this->portal->ownerIds($user)->first();
        abort_unless($ownerId, 403);

        $expense = OwnerExpense::create([
            'managed_landlord_id' => $ownerId, 'listing_id' => $listing?->id, 'category' => $data['category'],
            'description' => $data['description'] ?? null, 'amount' => $data['amount'], 'incurred_on' => $data['incurred_on'],
        ]);
        if ($request->hasFile('receipt')) {
            $f = $request->file('receipt');
            $expense->forceFill(['receipt_path' => $f->store("owners/{$ownerId}/receipts", self::DISK), 'receipt_name' => mb_substr($f->getClientOriginalName(), 0, 160)])->save();
        }

        return back()->with('success', 'Expense added.');
    }

    public function destroyExpense(Request $request, OwnerExpense $expense): RedirectResponse
    {
        abort_unless($this->portal->ownerIds($request->user())->contains($expense->managed_landlord_id), 404);
        if ($expense->receipt_path) {
            Storage::disk(self::DISK)->delete($expense->receipt_path);
        }
        $expense->delete();

        return back()->with('success', 'Expense removed.');
    }

    public function expenseReceipt(Request $request, OwnerExpense $expense): StreamedResponse
    {
        abort_unless($this->portal->ownerIds($request->user())->contains($expense->managed_landlord_id) && $expense->receipt_path, 404);

        return Storage::disk(self::DISK)->response($expense->receipt_path, $expense->receipt_name ?? 'receipt');
    }

    /** GET /owner/statements/{period}.pdf — a month (YYYY-MM) or a tax year summary (YYYY). */
    public function statement(Request $request, string $period, PdfService $pdf)
    {
        $user = $request->user();
        abort_unless(preg_match('/^\d{4}(-\d{2})?$/', $period), 404);
        $year = (int) substr($period, 0, 4);
        $statement = $this->portal->year($user, $year);
        if (strlen($period) === 7) {
            $month = collect($statement['months'])->firstWhere('month', $period);
            abort_unless($month, 404);
            $statement['months'] = [$month];
            $statement['ytd'] = $month;
            $statement['expense_lines'] = array_values(array_filter($statement['expense_lines'], fn ($l) => str_contains($l['date'], \Carbon\Carbon::parse($period . '-01')->format('M Y'))));
            $statement['maintenance_lines'] = array_values(array_filter($statement['maintenance_lines'], fn ($l) => $l['date'] && str_contains($l['date'], \Carbon\Carbon::parse($period . '-01')->format('M Y'))));
        }

        return $pdf->ownerStatement($user, $statement, $period, $request->boolean('download'));
    }

    // ── Maintenance ─────────────────────────────────────────────────────

    public function maintenance(Request $request, OwnerApprovals $approvals): Response
    {
        $user = $request->user();
        $listingIds = $this->portal->listingIds($user);

        $requests = MaintenanceRequest::whereIn('property_id', $listingIds)
            ->with(['property:id,title', 'quotes.contractor:id,business_name'])
            ->latest()->limit(60)->get()
            ->map(fn (MaintenanceRequest $r) => [
                'id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'property' => $r->property?->title,
                'category' => $r->category, 'urgency' => $r->urgency, 'status' => $r->status,
                'photos' => array_values(array_filter((array) ($r->photos ?? []))),
                'created' => $r->created_at?->format('d M Y'),
                'quotes' => $r->quotes->whereIn('status', ['sent', 'accepted'])->values()->map(fn (MaintenanceQuote $q) => [
                    'id' => $q->id, 'reference' => 'QT-' . str_pad((string) $q->id, 6, '0', STR_PAD_LEFT),
                    'contractor' => $q->contractor?->business_name, 'total' => (float) $q->total, 'vat' => (float) $q->vat_amount,
                    'lines' => collect($q->line_items ?? [])->map(fn ($l) => [
                        'label' => $l['label'] ?? $l['desc'] ?? '', 'qty' => $l['qty'] ?? $l['quantity'] ?? 1,
                        'amount' => (float) ($l['total'] ?? (($l['unit_price'] ?? $l['unit'] ?? 0) * ($l['qty'] ?? 1))),
                    ])->values(),
                    'notes' => $q->notes, 'status' => $q->status, 'owner_status' => $q->owner_status, 'owner_comment' => $q->owner_comment,
                    'awaiting_you' => $q->status === 'sent' && $q->owner_status === 'pending',
                ]),
            ]);

        return Inertia::render('Owner/Maintenance', [
            'owner'    => $this->ownerHeader($user),
            'requests' => $requests,
            'pending'  => $requests->sum(fn ($r) => collect($r['quotes'])->where('awaiting_you', true)->count()),
            'limit'    => $this->portal->owners($user)->first()?->approval_limit,
        ]);
    }

    public function decide(Request $request, MaintenanceQuote $quote, OwnerApprovals $approvals): RedirectResponse
    {
        $user = $request->user();
        $owner = $approvals->ownerFor($quote);
        abort_unless($owner && (int) $owner->user_id === (int) $user->id, 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'comment'  => [Rule::requiredIf($request->input('decision') === 'decline'), 'nullable', 'string', 'max:1000'],
        ], ['comment.required' => 'Tell the agency why you are declining, so they can come back with another option.']);
        if ($quote->status !== 'sent' || $quote->owner_status !== 'pending') {
            return back()->with('error', 'This quote is no longer waiting for your decision.');
        }

        $approvals->decide($quote, $data['decision'] === 'approve', $data['comment'] ?? null);

        return back()->with('success', $data['decision'] === 'approve'
            ? 'Quote approved. The agency will appoint the contractor.' : 'Quote declined. The agency has been told.');
    }

    public function updateLimit(Request $request): RedirectResponse
    {
        $data = $request->validate(['approval_limit' => ['nullable', 'numeric', 'min:0', 'max:1000000']]);
        ManagedLandlord::whereIn('id', $this->portal->ownerIds($request->user()))->update(['approval_limit' => $data['approval_limit'] ?? null]);

        return back()->with('success', $data['approval_limit'] === null || $data['approval_limit'] === ''
            ? 'Every quote will now come to you for approval (except emergencies).'
            : 'Repairs up to R ' . number_format((float) $data['approval_limit'], 0, '.', ' ') . ' can now go ahead without asking you first.');
    }

    // ── Documents ───────────────────────────────────────────────────────

    public function documents(Request $request): Response
    {
        $user = $request->user();
        $listingIds = $this->portal->listingIds($user);
        $leases = Lease::whereIn('listing_id', $listingIds)->with('listing:id,title')->latest('start_date')->get();
        $inspections = Inspection::whereIn('lease_id', $leases->pluck('id'))->where('status', 'completed')->with('lease.listing:id,title')->latest()->get();
        $year = (int) now()->year;

        return Inertia::render('Owner/Documents', [
            'owner'       => $this->ownerHeader($user),
            'mandates'    => $this->mandates($user)->map->toRow()->values(),
            'leases'      => $leases->map(fn (Lease $l) => ['id' => $l->id, 'property' => $l->listing?->title, 'status' => $l->status,
                'period' => trim(($l->start_date?->format('d M Y') ?? '') . ' – ' . ($l->end_date?->format('d M Y') ?? ''), ' –'),
                'url' => "/owner/leases/{$l->id}/agreement.pdf"])->values(),
            'inspections' => $inspections->map(fn (Inspection $i) => ['id' => $i->id, 'property' => $i->lease?->listing?->title,
                'type' => $i->type, 'date' => $i->updated_at?->format('d M Y'), 'url' => "/owner/inspections/{$i->id}/report.pdf"])->values(),
            'statements'  => collect(range(1, (int) now()->month))->reverse()->map(fn ($m) => [
                'label' => \Carbon\Carbon::create($year, $m, 1)->format('F Y'), 'url' => sprintf('/owner/statements/%04d-%02d.pdf', $year, $m)])->values(),
            'year_summaries' => collect([$year, $year - 1])->map(fn ($y) => ['label' => "{$y} income & expenses summary", 'url' => "/owner/statements/{$y}.pdf"])->values(),
        ]);
    }

    public function leaseAgreement(Request $request, Lease $lease, PdfService $pdf)
    {
        abort_unless($this->portal->listingIds($request->user())->contains($lease->listing_id), 404);

        return $pdf->leaseAgreement($lease, $request->boolean('download'));
    }

    public function inspectionReport(Request $request, Inspection $inspection, PdfService $pdf)
    {
        abort_unless($inspection->status === 'completed' && $this->portal->listingIds($request->user())->contains($inspection->lease?->listing_id), 404);

        return $pdf->inspectionReport($inspection, $request->boolean('download'));
    }

    // ── Banking (anti-fraud: password, confirmation letter, payouts held until the agency verifies) ──

    public function banking(Request $request): Response
    {
        $user = $request->user();
        $o = $this->portal->owners($user)->first();

        return Inertia::render('Owner/Banking', [
            'owner' => $this->ownerHeader($user),
            'bank'  => $o ? [
                'bank_name' => $o->bank_name, 'bank_account_holder' => $o->bank_account_holder, 'bank_account_masked' => $o->maskedAccount(),
                'bank_branch_code' => $o->bank_branch_code, 'bank_account_type' => $o->bank_account_type,
                'awaiting_verification' => $o->bankAwaitingVerification(), 'changed_at' => $o->bank_changed_at?->format('d M Y H:i'),
                'verified_at' => $o->bank_verified_at?->format('d M Y'),
            ] : null,
            'agencies' => $this->portal->owners($user)->count(),
        ]);
    }

    public function updateBanking(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'bank_name'           => ['required', 'string', 'max:120'],
            'bank_account_holder' => ['required', 'string', 'max:160'],
            'bank_account_number' => ['required', 'regex:/^\d{6,16}$/'],
            'bank_branch_code'    => ['required', 'regex:/^\d{4,8}$/'],
            'bank_account_type'   => ['required', 'string', 'max:40'],
            'confirmation_letter' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'current_password'    => ['required', 'string'],
        ], [
            'bank_account_number.regex' => 'Enter the account number using digits only.',
            'confirmation_letter.required' => 'Upload a bank confirmation letter (from your bank, not older than 3 months).',
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'That password is not correct.']);
        }

        foreach ($this->portal->owners($user) as $o) {
            $f = $request->file('confirmation_letter');
            $old = $o->bank_confirmation_path;
            $o->forceFill([
                'bank_name' => $data['bank_name'], 'bank_account_holder' => $data['bank_account_holder'],
                'bank_account_number' => $data['bank_account_number'], 'bank_branch_code' => $data['bank_branch_code'],
                'bank_account_type' => $data['bank_account_type'],
                'bank_changed_at' => now(), 'bank_verified_at' => null, 'paystack_recipient_code' => null,
                'bank_confirmation_path' => $f->store("owners/{$o->id}/bank", self::DISK),
                'bank_confirmation_name' => mb_substr($f->getClientOriginalName(), 0, 160),
            ])->save();
            if ($old) {
                Storage::disk(self::DISK)->delete($old);
            }

            $admin = ($a = Agency::find($o->agency_id)) ? User::find($a->user_id) : null;
            $admin?->notify(new OwnerPortalNotice(
                'Owner changed their bank details',
                "{$o->name} changed their bank details to {$data['bank_name']} ••••" . substr($data['bank_account_number'], -4)
                    . '. Payouts to them are held until you check the confirmation letter and mark the details verified.',
                '/agency/landlords', 'danger', 'Verify the details',
            ));
        }

        return back()->with('success', 'Bank details saved. Your agency will verify them against the letter before the next payout.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    private function listings(User $user)
    {
        return Listing::whereIn('managed_landlord_id', $this->portal->ownerIds($user))
            ->with(['agent:id,name,email,phone', 'leases' => fn ($q) => $q->with('tenant:id,name')->orderByDesc('start_date'), 'mandate'])
            ->orderBy('title')->get();
    }

    private function mandates(User $user)
    {
        return ListingMandate::whereIn('managed_landlord_id', $this->portal->ownerIds($user))->with(['listing:id,title,listing_type', 'capturedBy:id,name'])->get();
    }

    private function pendingQuotes(User $user)
    {
        return MaintenanceQuote::where('status', 'sent')->where('owner_status', 'pending')
            ->whereHas('request', fn ($q) => $q->whereIn('property_id', $this->portal->listingIds($user)))->get();
    }

    private function ownerHeader(User $user): array
    {
        $owners = $this->portal->owners($user);

        return ['name' => $user->name, 'agencies' => Agency::whereIn('id', $owners->pluck('agency_id'))->pluck('name')->values()];
    }

    private function bankSummary(User $user): array
    {
        $o = $this->portal->owners($user)->first();

        return ['has' => (bool) $o?->hasBankingDetails(), 'masked' => $o?->maskedAccount(), 'bank' => $o?->bank_name,
            'awaiting_verification' => (bool) $o?->bankAwaitingVerification()];
    }

    private function currentLease(Listing $l): ?Lease
    {
        return $l->leases->first(fn ($x) => in_array($x->status, ['active', 'pending'], true));
    }

    private function propertyCard(Listing $l): array
    {
        $lease = $this->currentLease($l);

        return ['id' => $l->id, 'title' => $l->title, 'suburb' => $l->suburb, 'image' => $l->primary_image, 'type' => $l->listing_type,
            'status' => $l->status, 'rent' => $lease ? (float) $lease->monthly_rent : null, 'tenant' => $lease?->tenant?->name,
            'mandate' => $l->mandate?->toRow()];
    }

    private function propertyDetail(Listing $l): array
    {
        $lease = $this->currentLease($l);
        $last = $lease ? RentPayment::where('lease_id', $lease->id)->where('due_date', '<=', now()->endOfMonth())->latest('due_date')->first() : null;
        $inq = Inquiry::where('listing_id', $l->id);

        return $this->propertyCard($l) + [
            'address' => trim(implode(', ', array_filter([$l->address, $l->suburb, $l->city])), ', '),
            'agent'   => $l->agent ? ['name' => $l->agent->name, 'email' => $l->agent->email, 'phone' => $l->agent->phone] : null,
            'lease'   => $lease ? [
                'tenant' => $lease->tenant?->name, // name only (POPIA)
                'start' => $lease->start_date?->format('d M Y'), 'end' => $lease->end_date?->format('d M Y'),
                'rent' => (float) $lease->monthly_rent, 'deposit' => (float) $lease->deposit_amount,
                'escalation' => $lease->escalation_percent !== null ? (float) $lease->escalation_percent : null,
                'rent_status' => $last ? ['period' => $last->due_date?->format('M Y'), 'status' => $last->status] : null,
                'ends_in_days' => $lease->end_date ? (int) now()->startOfDay()->diffInDays($lease->end_date, false) : null,
            ] : null,
            // Sale / letting activity on the listing (counts only — buyers' details stay with the agent).
            'activity' => [
                'views' => (int) $l->views_count,
                'enquiries' => (clone $inq)->count(),
                'viewings' => (clone $inq)->where('status', 'viewing')->count(),
                'offers' => (clone $inq)->where('status', 'offer')->count(),
                'last_30_days' => (clone $inq)->where('created_at', '>=', now()->subDays(30))->count(),
            ],
        ];
    }
}
