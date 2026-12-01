<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The mandate a property owner signed for a listing: captured by the agent
 * when listing the property, kept private (never on the public listing),
 * and shared between agent and agency. One per listing; a mandate with no
 * listing is a general one carried over from the owner record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_mandates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $t->foreignId('managed_landlord_id')->constrained('managed_landlords')->cascadeOnDelete();
            $t->foreignId('listing_id')->nullable()->unique()->constrained('listings')->nullOnDelete();
            $t->foreignId('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('mandate_type', 20);            // sale | rental_management | letting_only | sale_and_rental
            $t->string('mandate_kind', 10)->nullable(); // sole | open
            $t->date('starts_on')->nullable();
            $t->date('expires_on')->nullable();
            $t->string('document_path')->nullable();    // private disk
            $t->string('document_name', 160)->nullable();
            $t->timestamps();
            $t->index(['agency_id', 'expires_on']);
        });

        // Mandates captured on the owner record earlier move here (no listing).
        if (Schema::hasColumn('managed_landlords', 'mandate_type')) {
            DB::table('managed_landlords')->whereNotNull('mandate_type')->orWhereNotNull('mandate_end')->orderBy('id')
                ->get()->each(fn ($o) => DB::table('listing_mandates')->insert([
                    'agency_id' => $o->agency_id, 'managed_landlord_id' => $o->id, 'listing_id' => null,
                    'mandate_type' => $o->mandate_type ?: 'rental_management', 'mandate_kind' => $o->mandate_kind,
                    'starts_on' => $o->mandate_start, 'expires_on' => $o->mandate_end,
                    'created_at' => now(), 'updated_at' => now(),
                ]));
            Schema::table('managed_landlords', function (Blueprint $t) {
                $t->dropColumn(['mandate_type', 'mandate_kind', 'mandate_start', 'mandate_end']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('managed_landlords', function (Blueprint $t) {
            $t->string('mandate_type', 20)->nullable();
            $t->string('mandate_kind', 10)->nullable();
            $t->date('mandate_start')->nullable();
            $t->date('mandate_end')->nullable();
        });
        Schema::dropIfExists('listing_mandates');
    }
};
