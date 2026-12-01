<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Agency;
use App\Models\AgencyAgent;
use App\Models\Lease;
use App\Models\LandlordPayout;
use App\Models\Listing;
use App\Models\ListingMandate;
use App\Models\ManagedLandlord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Property owners and their mandates: captured by the agent in step 7 of the
 * listing form, private, visible to the agency under Property Owners, and the
 * commission split is set by the agency only.
 */
class AgencyPropertyOwnersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agency $agency;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        [$this->admin, $this->agency, $this->agent] = $this->agencyWithAgent('Sandton Realty');
    }

    private function agencyWithAgent(string $name): array
    {
        $admin = User::factory()->create(['role' => Role::AgencyAdmin, 'status' => UserStatus::Active]);
        $admin->assignRole(Role::AgencyAdmin->value);
        $agency = Agency::create(['user_id' => $admin->id, 'name' => $name, 'slug' => Str::slug($name) . '-' . $admin->id, 'email' => $admin->email,
            'status' => 'active', 'eaab_ffc_number' => 'F1', 'eaab_ffc_expires_at' => now()->addYear(),
            'subscription_plan' => 'growth', 'subscription_expires_at' => now()->addYear()]);
        $agent = User::factory()->create(['role' => Role::Agent, 'status' => UserStatus::Active]);
        $agent->assignRole(Role::Agent->value);
        AgencyAgent::create(['agency_id' => $agency->id, 'user_id' => $agent->id, 'commission_split_percent' => 50, 'lead_allocation_position' => 0,
            'ffc_number' => 'A' . $agent->id, 'ffc_certificate_path' => 'ffc/x.pdf', 'ffc_expires_at' => CarbonImmutable::now()->addYear(), 'status' => 'active']);

        return [$admin, $agency, $agent];
    }

    private function listingPayload(array $extra = []): array
    {
        return $extra + [
            'listing_type' => 'long_term_rent', 'title' => 'Rosebank 2 bed flat', 'property_type' => 'apartment',
            'listing_structure' => 'single_unit', 'monthly_rent' => 9000, 'suburb' => 'Rosebank', 'city' => 'Johannesburg',
        ];
    }

    #[Test]
    public function the_agent_captures_the_owner_and_mandate_when_listing_and_it_stays_private(): void
    {
        // Step 7 is required on the website.
        $this->actingAs($this->agent)->post('/agent/listings', $this->listingPayload())
            ->assertSessionHasErrors(['owner_name', 'mandate_kind', 'mandate_end']);

        $this->actingAs($this->agent)->post('/agent/listings', $this->listingPayload([
            'owner_name' => 'Thandi Mokoena', 'owner_phone' => '082 000 0000', 'owner_email' => 'thandi@example.test',
            'mandate_kind' => 'sole', 'mandate_start' => now()->toDateString(), 'mandate_end' => now()->addDays(20)->toDateString(),
            'mandate_document' => UploadedFile::fake()->create('mandate.pdf', 120, 'application/pdf'),
        ]))->assertRedirect('/agent/listings');

        $listing = Listing::where('title', 'Rosebank 2 bed flat')->firstOrFail();
        $owner = ManagedLandlord::where('name', 'Thandi Mokoena')->firstOrFail();
        $m = ListingMandate::where('listing_id', $listing->id)->firstOrFail();
        $this->assertSame($owner->id, $listing->managed_landlord_id);
        $this->assertNull($listing->landlord_split_percent);                 // the agency sets the split
        $this->assertSame('rental_management', $m->mandate_type);            // default for a rental
        $this->assertSame('sole', $m->mandate_kind);
        $this->assertSame($this->agent->id, $m->captured_by);
        Storage::disk('local')->assertExists($m->document_path);              // private disk, not public
        $this->assertStringNotContainsString('public', $m->document_path);

        // Never on the published listing.
        $this->get("/properties/{$listing->slug}")->assertOk()->assertDontSee('Thandi Mokoena')->assertDontSee('mandate.pdf');

        // Agent and agency see it, with the document.
        $this->actingAs($this->agent)->get('/agent/owners')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Agent/Owners')->where('counts.expiring', 1)
            ->where('owners.0.name', 'Thandi Mokoena')->where('owners.0.mandates.0.has_document', true));
        $this->actingAs($this->admin)->get('/agency/landlords')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('mandates.expiring', 1)
            ->where('landlords.0.mandates.0.listing', 'Rosebank 2 bed flat')
            ->where('landlords.0.mandates.0.kind_label', 'Sole (exclusive)')
            ->where('landlords.0.properties.0.needs_split', true));
        $this->actingAs($this->agent)->get("/mandates/{$m->id}/document")->assertOk();
        $this->actingAs($this->admin)->get("/mandates/{$m->id}/document?download=1")->assertOk()->assertDownload('mandate.pdf');

        // Other agencies and other agents can't open or change it.
        [$otherAdmin, , $otherAgent] = $this->agencyWithAgent('Other Realty');
        $this->actingAs($otherAdmin)->get("/mandates/{$m->id}/document")->assertNotFound();
        $this->actingAs($otherAgent)->post("/mandates/{$m->id}", ['mandate_kind' => 'open'])->assertNotFound();
        auth()->logout();
        $this->get("/mandates/{$m->id}/document")->assertRedirect();

        // A later listing for the same owner picks the existing record.
        $this->actingAs($this->agent)->post('/agent/listings', $this->listingPayload([
            'title' => 'Second flat', 'owner_id' => $owner->id, 'mandate_kind' => 'open', 'mandate_end' => now()->addYear()->toDateString(),
        ]))->assertRedirect('/agent/listings');
        $this->assertSame(1, ManagedLandlord::count());
        $this->assertSame(2, ListingMandate::where('managed_landlord_id', $owner->id)->count());
    }

    #[Test]
    public function only_the_agency_sets_the_split_and_payouts_wait_for_it(): void
    {
        $owner = ManagedLandlord::create(['agency_id' => $this->agency->id, 'name' => 'Sipho', 'bank_name' => 'FNB', 'bank_account_holder' => 'S',
            'bank_account_number' => '62000000001', 'bank_branch_code' => '250655']);
        $listing = Listing::create(['ulid' => (string) Str::ulid(), 'owner_type' => Agency::class, 'owner_id' => $this->agency->id, 'agent_id' => $this->agent->id,
            'title' => 'Let flat', 'slug' => 'let-' . Str::random(5), 'listing_type' => 'long_term_rent', 'property_type' => 'apartment',
            'status' => 'leased', 'monthly_rent' => 10000, 'listing_structure' => 'single_unit', 'managed_landlord_id' => $owner->id]);
        $tenant = User::factory()->create(['role' => Role::Tenant, 'status' => UserStatus::Active]);
        Lease::create(['listing_id' => $listing->id, 'tenant_id' => $tenant->id, 'agent_id' => $this->agent->id, 'start_date' => now()->subMonth(),
            'end_date' => now()->addYear(), 'monthly_rent' => 10000, 'deposit_amount' => 10000, 'status' => 'active']);

        // No split yet: nothing to pay.
        $this->actingAs($this->admin)->post('/agency/landlords/run-payout')->assertSessionHas('error');
        $this->assertSame(0, LandlordPayout::count());

        // The agent can't set it (agency route).
        $this->actingAs($this->agent)->post('/agency/landlords/link-property', ['listing_id' => $listing->id, 'managed_landlord_id' => $owner->id,
            'landlord_split_percent' => 50, 'agency_split_percent' => 25, 'agent_split_percent' => 25])->assertForbidden();
        $this->assertNull($listing->fresh()->landlord_split_percent);
        $this->actingAs($this->agent)->get('/agency/landlords')->assertForbidden(); // agents don't reach agency pages at all

        $this->actingAs($this->admin)->post('/agency/landlords/link-property', ['listing_id' => $listing->id, 'managed_landlord_id' => $owner->id,
            'landlord_split_percent' => 90, 'agency_split_percent' => 7, 'agent_split_percent' => 3])->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/agency/landlords/run-payout')->assertSessionHas('success');
        $this->assertEquals(9000, (float) LandlordPayout::value('landlord_amount'));
    }

    #[Test]
    public function the_agency_updates_a_mandate_and_edits_keep_the_saved_account_number(): void
    {
        $owner = ManagedLandlord::create(['agency_id' => $this->agency->id, 'name' => 'Sipho', 'bank_name' => 'FNB', 'bank_account_holder' => 'S',
            'bank_account_number' => '62000000001', 'bank_branch_code' => '250655']);
        $m = ListingMandate::create(['agency_id' => $this->agency->id, 'managed_landlord_id' => $owner->id, 'mandate_type' => 'sale',
            'mandate_kind' => 'open', 'expires_on' => now()->subDay()]);

        $this->actingAs($this->admin)->get('/agency/landlords')->assertInertia(fn (Assert $p) => $p->where('mandates.expired', 1));
        $this->actingAs($this->admin)->post("/mandates/{$m->id}", ['mandate_kind' => 'sole', 'mandate_end' => now()->addYear()->toDateString(),
            'mandate_document' => UploadedFile::fake()->image('signed.jpg')])->assertSessionHas('success', 'Mandate updated.');
        $m->refresh();
        $this->assertSame('sole', $m->mandate_kind);
        $this->assertSame('active', $m->status()['status']);
        $this->assertSame('signed.jpg', $m->document_name);
        $this->actingAs($this->admin)->post("/mandates/{$m->id}", ['mandate_start' => '2027-01-01', 'mandate_end' => '2026-01-01'])
            ->assertSessionHasErrors('mandate_end');

        $this->actingAs($this->admin)->patch("/agency/landlords/{$owner->id}", ['name' => 'Sipho Dlamini', 'bank_name' => 'FNB',
            'bank_account_holder' => 'S', 'bank_account_number' => '', 'bank_branch_code' => '250655'])->assertSessionHas('success', 'Property owner updated.');
        $this->assertSame('62000000001', $owner->fresh()->bank_account_number);
    }
}
