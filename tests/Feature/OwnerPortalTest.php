<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Agency;
use App\Models\AgencyAgent;
use App\Models\Contractor;
use App\Models\Invitation;
use App\Models\LandlordPayout;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\ListingMandate;
use App\Models\MaintenanceInvoice;
use App\Models\MaintenanceQuote;
use App\Models\MaintenanceRequest;
use App\Models\ManagedLandlord;
use App\Models\OwnerExpense;
use App\Models\User;
use App\Notifications\OwnerPortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The Property Owner portal: invitation, approvals, banking protection, income. */
class OwnerPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agency $agency;

    private User $agent;

    private ManagedLandlord $owner;

    private Listing $listing;

    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Notification::fake();

        $this->admin = User::factory()->create(['role' => Role::AgencyAdmin, 'status' => UserStatus::Active]);
        $this->admin->assignRole('agency_admin');
        $this->agency = Agency::create(['user_id' => $this->admin->id, 'name' => 'Sandton Realty', 'slug' => 'sr-' . Str::random(5), 'email' => $this->admin->email,
            'status' => 'active', 'eaab_ffc_number' => 'F1', 'eaab_ffc_expires_at' => now()->addYear(), 'subscription_plan' => 'growth', 'subscription_expires_at' => now()->addYear()]);
        $this->agent = $this->makeAgent();
        $this->owner = ManagedLandlord::create(['agency_id' => $this->agency->id, 'name' => 'Thandi Mokoena', 'email' => 'thandi@example.test',
            'bank_name' => 'FNB', 'bank_account_holder' => 'T Mokoena', 'bank_account_number' => '62000000001', 'bank_branch_code' => '250655']);
        $this->listing = Listing::create(['ulid' => (string) Str::ulid(), 'owner_type' => Agency::class, 'owner_id' => $this->agency->id, 'agent_id' => $this->agent->id,
            'title' => 'Rosebank flat', 'slug' => 'rb-' . Str::random(5), 'listing_type' => 'long_term_rent', 'property_type' => 'apartment', 'status' => 'leased',
            'monthly_rent' => 10000, 'listing_structure' => 'single_unit', 'managed_landlord_id' => $this->owner->id,
            'landlord_split_percent' => 90, 'agency_split_percent' => 7, 'agent_split_percent' => 3]);
        ListingMandate::create(['agency_id' => $this->agency->id, 'managed_landlord_id' => $this->owner->id, 'listing_id' => $this->listing->id,
            'captured_by' => $this->agent->id, 'mandate_type' => 'rental_management', 'mandate_kind' => 'sole', 'expires_on' => now()->addYear()]);
        $this->tenant = User::factory()->create(['role' => Role::Tenant, 'status' => UserStatus::Active, 'name' => 'Sipho Tenant']);
        Lease::create(['listing_id' => $this->listing->id, 'tenant_id' => $this->tenant->id, 'agency_id' => $this->agency->id, 'agent_id' => $this->agent->id,
            'start_date' => now()->subMonths(3), 'end_date' => now()->addMonths(9), 'monthly_rent' => 10000, 'deposit_amount' => 10000, 'status' => 'active']);
    }

    private function makeAgent(): User
    {
        $u = User::factory()->create(['role' => Role::Agent, 'status' => UserStatus::Active]);
        $u->assignRole('agent');
        AgencyAgent::create(['agency_id' => $this->agency->id, 'user_id' => $u->id, 'commission_split_percent' => 50, 'lead_allocation_position' => 0,
            'ffc_number' => 'A' . $u->id, 'ffc_certificate_path' => 'ffc/x.pdf', 'ffc_expires_at' => CarbonImmutable::now()->addYear(), 'status' => 'active']);

        return $u;
    }

    /** Invite + accept: returns the owner's login. */
    private function ownerLogin(): User
    {
        $this->actingAs($this->agent)->post("/owners/{$this->owner->id}/invite")->assertSessionHas('success');
        $inv = Invitation::where('role', 'owner')->latest('id')->firstOrFail();
        auth()->logout();
        $this->post("/invite/{$inv->token}", ['name' => 'Thandi Mokoena', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123', 'terms_accepted' => true])
            ->assertRedirect(route('dashboard'));
        auth()->logout();

        return User::where('email', 'thandi@example.test')->firstOrFail();
    }

    private function quote(string $urgency = 'medium', float $total = 3000): MaintenanceQuote
    {
        $cUser = User::factory()->create(['role' => Role::Contractor, 'status' => UserStatus::Active]);
        $contractor = Contractor::create(['user_id' => $cUser->id, 'business_name' => 'Fix-It Plumbing', 'status' => 'active']);
        $req = MaintenanceRequest::create(['property_id' => $this->listing->id, 'submitted_by' => $this->tenant->id, 'title' => 'Burst geyser',
            'description' => 'Leaking', 'category' => 'plumbing', 'urgency' => $urgency, 'status' => 'awaiting_quotes']);

        return MaintenanceQuote::create(['maintenance_request_id' => $req->id, 'contractor_id' => $contractor->id, 'line_items' => [['label' => 'Geyser', 'qty' => 1, 'unit_price' => $total, 'total' => $total]],
            'subtotal' => $total, 'vat_amount' => 0, 'total' => $total, 'status' => 'sent', 'sent_at' => now()]);
    }

    #[Test]
    public function only_their_agent_or_the_agency_invites_and_the_owner_lands_in_their_portal(): void
    {
        $stranger = $this->makeAgent(); // same agency, but not this owner's agent
        $this->actingAs($stranger)->post("/owners/{$this->owner->id}/invite")->assertNotFound();

        $user = $this->ownerLogin();
        $this->assertTrue($user->hasRole('owner'));
        $this->assertSame($user->id, $this->owner->fresh()->user_id);
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('owner.overview'));
        $this->actingAs($user)->get('/owner')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Owner/Overview')
            ->where('owner.agencies.0', 'Sandton Realty')->where('properties.0.tenant', 'Sipho Tenant')->where('mandates.0.kind', 'sole'));
        $this->actingAs($user)->get('/owner/properties')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('properties.0.lease.deposit', 10000)->missing('properties.0.lease.tenant_email'));

        // Other roles can't open the portal; the agency sees the portal is active.
        $this->actingAs($this->tenant)->get('/owner')->assertForbidden();
        $this->actingAs($this->agent)->get('/owner')->assertForbidden();
        $this->actingAs($this->admin)->get('/agency/landlords')->assertInertia(fn (Assert $p) => $p->where('landlords.0.portal', 'active'));
    }

    #[Test]
    public function the_listing_agent_can_invite_an_owner_linked_before_mandates_existed(): void
    {
        ListingMandate::query()->delete(); // linked by the agency, no mandate captured

        $this->actingAs($this->agent)->get('/agent/tenants')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('active.0.owner.name', 'Thandi Mokoena')->where('active.0.owner.portal', 'none'));
        $this->actingAs($this->agent)->get('/agent/owners')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('owners.0.name', 'Thandi Mokoena')->where('owners.0.mandates', []));
        $this->actingAs($this->agent)->post("/owners/{$this->owner->id}/invite")->assertSessionHas('success');
        $this->assertNotNull($this->owner->fresh()->invited_at);
    }

    #[Test]
    public function the_owner_reads_the_signed_mandate_but_cannot_change_it(): void
    {
        $user = $this->ownerLogin();
        $m = ListingMandate::firstOrFail();
        $this->actingAs($user)->get("/mandates/{$m->id}/document")->assertNotFound(); // not uploaded yet

        Storage::disk('local')->put('mandates/x/signed.pdf', '%PDF-1.4 test');
        $m->forceFill(['document_path' => 'mandates/x/signed.pdf', 'document_name' => 'signed.pdf'])->save();
        $this->actingAs($user)->get("/mandates/{$m->id}/document")->assertOk();
        $this->actingAs($user)->post("/mandates/{$m->id}", ['mandate_kind' => 'open'])->assertNotFound();
        $this->assertSame('sole', $m->fresh()->mandate_kind);
    }

    #[Test]
    public function quotes_above_the_limit_wait_for_the_owner_emergencies_and_small_jobs_do_not(): void
    {
        $user = $this->ownerLogin();
        $q = $this->quote();

        // Blocked until the owner approves.
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$q->id}/accept")->assertSessionHas('error');
        $this->assertSame('sent', $q->fresh()->status);
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$q->id}/send-to-owner")->assertSessionHas('success');
        $this->assertSame('pending', $q->fresh()->owner_status);
        Notification::assertSentTo($user, OwnerPortalNotice::class);

        // Declining needs a reason; approving lets the agency appoint.
        $this->actingAs($user)->post("/owner/maintenance/quotes/{$q->id}/decide", ['decision' => 'decline'])->assertSessionHasErrors('comment');
        $this->actingAs($user)->post("/owner/maintenance/quotes/{$q->id}/decide", ['decision' => 'approve'])->assertSessionHas('success');
        Notification::assertSentTo($this->admin, OwnerPortalNotice::class);
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$q->id}/accept")->assertSessionHas('success');
        $this->assertSame('accepted', $q->fresh()->status);

        // Emergency: straight through, owner told.
        $e = $this->quote('emergency', 9000);
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$e->id}/accept")->assertSessionHas('success');
        $this->assertSame('accepted', $e->fresh()->status);

        // Within the owner's limit: straight through.
        $this->actingAs($user)->post('/owner/approval-limit', ['approval_limit' => 2500])->assertSessionHas('success');
        $small = $this->quote('low', 1800);
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$small->id}/accept")->assertSessionHas('success');
        $this->assertSame('accepted', $small->fresh()->status);

        // Another owner can't decide on this owner's quotes.
        $q2 = $this->quote('medium', 5000);
        $this->actingAs($this->admin)->post("/agency/maintenance/quotes/{$q2->id}/send-to-owner");
        $other = User::factory()->create(['role' => Role::Owner, 'status' => UserStatus::Active]);
        $other->assignRole('owner');
        ManagedLandlord::create(['agency_id' => $this->agency->id, 'name' => 'Other'])->forceFill(['user_id' => $other->id])->save();
        $this->actingAs($other)->post("/owner/maintenance/quotes/{$q2->id}/decide", ['decision' => 'approve'])->assertNotFound();
    }

    #[Test]
    public function a_bank_change_needs_the_password_and_a_letter_and_holds_payouts_until_verified(): void
    {
        $user = $this->ownerLogin();
        $payload = ['bank_name' => 'Capitec', 'bank_account_holder' => 'T Mokoena', 'bank_account_number' => '1500000002', 'bank_branch_code' => '470010',
            'bank_account_type' => 'Savings', 'confirmation_letter' => UploadedFile::fake()->create('letter.pdf', 50, 'application/pdf')];

        $this->actingAs($user)->post('/owner/banking', $payload + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame('FNB', $this->owner->fresh()->bank_name);

        $this->actingAs($user)->post('/owner/banking', $payload + ['current_password' => 'secret-pass-123'])->assertSessionHas('success');
        $o = $this->owner->fresh();
        $this->assertSame('Capitec', $o->bank_name);
        $this->assertTrue($o->bankAwaitingVerification());
        Notification::assertSentTo($this->admin, OwnerPortalNotice::class, fn ($n) => str_contains($n->title, 'bank details'));
        $this->actingAs($this->admin)->get('/agency/landlords')->assertInertia(fn (Assert $p) => $p->where('landlords.0.bank_awaiting_verification', true));
        $this->actingAs($this->admin)->get("/agency/landlords/{$o->id}/bank-letter")->assertOk();

        // Held, then released once verified.
        $this->actingAs($this->admin)->post('/agency/landlords/run-payout')->assertSessionHas('success', fn ($m) => str_contains($m, 'verify a bank change'));
        $this->assertSame('pending', LandlordPayout::firstOrFail()->status);
        LandlordPayout::query()->delete();
        $this->actingAs($this->admin)->post("/agency/landlords/{$o->id}/verify-bank")->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/agency/landlords/run-payout')->assertSessionHas('success');
        $this->assertSame('paid', LandlordPayout::firstOrFail()->status);
        Notification::assertSentTo($user, OwnerPortalNotice::class, fn ($n) => str_contains($n->title, 'payout'));
    }

    #[Test]
    public function income_is_gross_rent_less_commission_maintenance_and_own_expenses(): void
    {
        $user = $this->ownerLogin();
        $month = now()->startOfMonth();
        LandlordPayout::create(['agency_id' => $this->agency->id, 'managed_landlord_id' => $this->owner->id, 'listing_id' => $this->listing->id,
            'period_month' => $month->toDateString(), 'rent_amount' => 10000, 'landlord_amount' => 9000, 'agency_amount' => 700, 'agent_amount' => 300, 'status' => 'paid']);
        $q = $this->quote();
        MaintenanceInvoice::create(['maintenance_request_id' => $q->maintenance_request_id, 'contractor_id' => $q->contractor_id, 'line_items' => [],
            'invoice_subtotal' => 1200, 'vat_amount' => 0, 'invoice_total' => 1200, 'status' => 'paid', 'paid_at' => $month]);

        $this->actingAs($user)->post('/owner/expenses', ['category' => 'rates_taxes', 'listing_id' => $this->listing->id, 'amount' => 850,
            'incurred_on' => $month->toDateString(), 'receipt' => UploadedFile::fake()->image('r.jpg')])->assertSessionHas('success');

        $this->actingAs($user)->get('/owner/finance')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Owner/Finance')
            ->where('statement.ytd.gross', 10000)->where('statement.ytd.commission', 1000)->where('statement.ytd.maintenance', 1200)
            ->where('statement.ytd.expenses', 850)->where('statement.ytd.net', 6950)->where('statement.ytd.paid_to_you', 9000)
            ->where('expenses.0.category_label', 'Rates & taxes'));

        $this->actingAs($user)->get('/owner/statements/' . $month->format('Y-m') . '.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($user)->get('/owner/statements/' . $month->format('Y') . '.pdf')->assertOk();

        // Expenses are private to the owner.
        $exp = OwnerExpense::firstOrFail();
        $this->actingAs($user)->get("/owner/expenses/{$exp->id}/receipt")->assertOk();
        $this->actingAs($this->agent)->delete("/owner/expenses/{$exp->id}")->assertForbidden();
    }
}
