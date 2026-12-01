<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Agency;
use App\Models\AgencyAgent;
use App\Models\Inquiry;
use App\Models\Listing;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Agency → Agents → ⋯ → Delete agent. */
class AgencyRemoveAgentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Agency $agency;

    private User $leaving;

    private User $staying;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        [$this->owner, $this->agency] = $this->makeAgency('Sandton Realty');
        $this->leaving = $this->makeAgent('Thabo Leaving', $this->agency);
        $this->staying = $this->makeAgent('Aisha Staying', $this->agency);
    }

    private function makeAgency(string $name): array
    {
        $owner = User::factory()->create(['role' => Role::AgencyAdmin, 'status' => UserStatus::Active]);
        $owner->assignRole(Role::AgencyAdmin->value);
        $agency = Agency::create(['user_id' => $owner->id, 'name' => $name, 'slug' => Str::slug($name) . '-' . $owner->id, 'email' => $owner->email,
            'status' => 'active', 'subscription_plan' => 'growth', 'subscription_expires_at' => now()->addYear()]);

        return [$owner, $agency];
    }

    private function makeAgent(string $name, Agency $agency, ?User $user = null): User
    {
        $user ??= tap(User::factory()->create(['role' => Role::Agent, 'status' => UserStatus::Active, 'name' => $name]))->assignRole(Role::Agent->value);
        AgencyAgent::create(['agency_id' => $agency->id, 'user_id' => $user->id, 'commission_split_percent' => 50, 'lead_allocation_position' => 0,
            'ffc_number' => 'F' . $user->id, 'ffc_expires_at' => CarbonImmutable::now()->addYear(), 'status' => 'active']);

        return $user;
    }

    private function listing(string $status, ?User $agent): Listing
    {
        return Listing::create(['ulid' => (string) Str::ulid(), 'owner_type' => Agency::class, 'owner_id' => $this->agency->id, 'agent_id' => $agent?->id,
            'title' => "Listing {$status} " . Str::random(4), 'slug' => Str::random(10), 'listing_type' => 'for_sale', 'property_type' => 'house',
            'status' => $status, 'sale_price' => 1000000, 'listing_structure' => 'single_unit']);
    }

    private function lead(Listing $l, string $status, User $to): Inquiry
    {
        return Inquiry::create(['listing_id' => $l->id, 'name' => 'Buyer', 'email' => 'b@example.test', 'assigned_to' => $to->id,
            'source' => 'website', 'status' => $status]);
    }

    private function pivot(User $u): AgencyAgent
    {
        return AgencyAgent::where('agency_id', $this->agency->id)->where('user_id', $u->id)->firstOrFail();
    }

    #[Test]
    public function deleting_an_agent_hands_live_work_over_keeps_history_and_closes_the_account(): void
    {
        $live = $this->listing('available', $this->leaving);
        $sold = $this->listing('sold', $this->leaving);
        $open = $this->lead($live, 'viewing', $this->leaving);
        $closed = $this->lead($sold, 'closed', $this->leaving);
        $region = DB::table('crm_regions')->insertGetId(['agency_id' => $this->agency->id, 'slug' => 'gp', 'name' => 'Gauteng', 'created_at' => now(), 'updated_at' => now()]);
        $suburb = DB::table('crm_suburbs')->insertGetId(['crm_region_id' => $region, 'agency_id' => $this->agency->id, 'name' => 'Montana', 'created_at' => now(), 'updated_at' => now()]);
        $schemeId = DB::table('crm_schemes')->insertGetId(['crm_suburb_id' => $suburb, 'agency_id' => $this->agency->id, 'agent_id' => $this->leaving->id, 'name' => 'SS Test',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_prospects')->insert(['crm_scheme_id' => $schemeId, 'agency_id' => $this->agency->id, 'agent_id' => $this->leaving->id,
            'owner_name' => 'OWNER ONE', 'status' => 'not_contacted', 'created_at' => now(), 'updated_at' => now()]);
        $wa = WhatsAppAccount::create(['agent_id' => $this->leaving->id, 'agency_id' => $this->agency->id, 'waba_id' => '1', 'phone_number_id' => '2',
            'access_token' => 'EAAG-x-1234567890', 'status' => 'connected']);
        $this->leaving->createToken('app');

        // The dialog gets the counts.
        $this->actingAs($this->owner)->get('/agency/agents')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('agents', fn ($rows) => collect($rows)->firstWhere('user_id', $this->leaving->id)['workload'] == ['listings' => 1, 'open_leads' => 1, 'leases' => 0, 'farming' => 1]
                && collect($rows)->firstWhere('user_id', $this->leaving->id)['can_remove'] === true));

        $this->actingAs($this->owner)->delete('/agency/agents/' . $this->pivot($this->leaving)->id, ['transfer_to' => $this->staying->id])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'deleted') && str_contains($m, 'Aisha Staying'));

        $this->assertSame($this->staying->id, $live->fresh()->agent_id);
        $this->assertSame($this->leaving->id, $sold->fresh()->agent_id);          // history keeps their name
        $this->assertSame($this->staying->id, $open->fresh()->assigned_to);
        $this->assertSame($this->leaving->id, $closed->fresh()->assigned_to);
        $this->assertSame($this->staying->id, DB::table('crm_prospects')->value('agent_id'));
        $this->assertSame('archived', $wa->fresh()->status);
        $this->assertFalse(AgencyAgent::where('user_id', $this->leaving->id)->exists());

        $gone = User::withTrashed()->find($this->leaving->id);
        $this->assertTrue($gone->trashed());                                      // soft delete only
        $this->assertSame('Thabo Leaving', $gone->name);
        $this->assertStringEndsWith('@deleted.invalid', $gone->email);           // email free for a new invite
        $this->assertSame(0, $gone->tokens()->count());
    }

    #[Test]
    public function unassigned_handover_and_an_agent_of_two_agencies_keeps_their_account(): void
    {
        [, $other] = $this->makeAgency('Other Realty');
        $this->makeAgent('Thabo Leaving', $other, $this->leaving);
        $live = $this->listing('available', $this->leaving);

        $this->actingAs($this->owner)->delete('/agency/agents/' . $this->pivot($this->leaving)->id)
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'removed from the agency') && str_contains($m, 'unassigned'));

        $this->assertNull($live->fresh()->agent_id);
        $this->assertFalse($this->leaving->fresh()->trashed());                  // still works for the other agency
        $this->assertTrue(AgencyAgent::where('user_id', $this->leaving->id)->where('agency_id', $other->id)->exists());
    }

    #[Test]
    public function the_owner_and_other_agencies_cannot_delete(): void
    {
        $ownerRow = $this->makeAgent('Owner as agent', $this->agency, $this->owner);
        $this->actingAs($this->owner)->delete('/agency/agents/' . $this->pivot($ownerRow)->id)->assertSessionHas('error');
        $this->assertTrue(AgencyAgent::where('user_id', $this->owner->id)->exists());

        [$strangerOwner] = $this->makeAgency('Stranger Realty');
        $this->actingAs($strangerOwner)->delete('/agency/agents/' . $this->pivot($this->leaving)->id)->assertNotFound();

        // Handing work to someone outside the agency is refused.
        [, $elsewhere] = $this->makeAgency('Elsewhere');
        $outsider = $this->makeAgent('Outsider', $elsewhere);
        $this->actingAs($this->owner)->delete('/agency/agents/' . $this->pivot($this->leaving)->id, ['transfer_to' => $outsider->id])
            ->assertSessionHasErrors('transfer_to');
        $this->assertTrue(AgencyAgent::where('user_id', $this->leaving->id)->exists());
    }
}
