<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Agency;
use App\Models\ManagedLandlord;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Agency → Property Owners (managed_landlords) with their mandate. */
class AgencyPropertyOwnersTest extends TestCase
{
    use RefreshDatabase;

    private function agency(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create(['role' => Role::AgencyAdmin, 'status' => UserStatus::Active]);
        $owner->assignRole(Role::AgencyAdmin->value);
        $agency = Agency::create(['user_id' => $owner->id, 'name' => 'Sandton Realty', 'slug' => 'sr-' . Str::random(5), 'email' => $owner->email,
            'status' => 'active', 'subscription_plan' => 'growth', 'subscription_expires_at' => now()->addYear()]);

        return [$owner, $agency];
    }

    #[Test]
    public function an_owner_is_added_with_a_mandate_and_flagged_before_it_expires(): void
    {
        [$user, $agency] = $this->agency();

        $this->actingAs($user)->post('/agency/landlords', [
            'name' => 'Thandi Mokoena', 'phone' => '082 000 0000',
            'mandate_type' => 'rental_management', 'mandate_kind' => 'sole',
            'mandate_start' => now()->subMonths(11)->toDateString(), 'mandate_end' => now()->addDays(10)->toDateString(),
            'bank_name' => 'FNB', 'bank_account_holder' => 'T Mokoena', 'bank_account_number' => '62000000001', 'bank_branch_code' => '250655',
        ])->assertSessionHas('success', 'Property owner added.');
        ManagedLandlord::create(['agency_id' => $agency->id, 'name' => 'Expired Owner', 'mandate_type' => 'sale', 'mandate_end' => now()->subDay()]);
        ManagedLandlord::create(['agency_id' => $agency->id, 'name' => 'No Mandate Yet']);

        $this->actingAs($user)->get('/agency/landlords')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Agency/Landlords')
            ->where('mandates', ['expiring' => 1, 'expired' => 1])
            ->where('mandate_types.letting_only', 'Letting only')
            ->where('landlords', function ($rows) {
                $by = collect($rows)->keyBy('name');

                return $by['Thandi Mokoena']['mandate']['status'] === 'expiring'
                    && $by['Thandi Mokoena']['mandate']['days_left'] === 10
                    && $by['Thandi Mokoena']['mandate']['kind'] === 'sole'
                    && $by['Thandi Mokoena']['mandate']['type_label'] === 'Rental management'
                    && $by['Expired Owner']['mandate']['status'] === 'expired'
                    && $by['No Mandate Yet']['mandate']['status'] === 'none';
            }));
    }

    #[Test]
    public function editing_keeps_the_saved_account_number_and_checks_the_dates(): void
    {
        [$user, $agency] = $this->agency();
        $o = ManagedLandlord::create(['agency_id' => $agency->id, 'name' => 'Sipho', 'bank_name' => 'FNB', 'bank_account_holder' => 'S',
            'bank_account_number' => '62000000001', 'bank_branch_code' => '250655']);

        $this->actingAs($user)->patch("/agency/landlords/{$o->id}", [
            'name' => 'Sipho Dlamini', 'mandate_type' => 'sale_and_rental', 'mandate_kind' => 'open',
            'mandate_start' => '2026-12-01', 'mandate_end' => '2027-06-01',
            'bank_name' => 'FNB', 'bank_account_holder' => 'S', 'bank_account_number' => '', 'bank_branch_code' => '250655',
        ])->assertSessionHas('success', 'Property owner updated.');
        $o->refresh();
        $this->assertSame('Sipho Dlamini', $o->name);
        $this->assertSame('62000000001', $o->bank_account_number); // blank on edit keeps it
        $this->assertSame('2027-06-01', $o->mandate_end->toDateString());

        // Expiry before the start date, or an unknown mandate type, is refused.
        $this->actingAs($user)->patch("/agency/landlords/{$o->id}", ['name' => 'Sipho', 'mandate_start' => '2027-01-01', 'mandate_end' => '2026-01-01'])
            ->assertSessionHasErrors('mandate_end');
        $this->actingAs($user)->patch("/agency/landlords/{$o->id}", ['name' => 'Sipho', 'mandate_type' => 'forever'])
            ->assertSessionHasErrors('mandate_type');

        // Another agency can't edit it.
        [$other] = $this->agency();
        $this->actingAs($other)->patch("/agency/landlords/{$o->id}", ['name' => 'Hijack'])->assertForbidden();
    }
}
