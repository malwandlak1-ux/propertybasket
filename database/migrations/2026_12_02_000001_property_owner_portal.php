<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Property Owner portal: owners (managed_landlords) invited by an agent get a
 * login (role "owner"), approve maintenance quotes above their approval
 * limit, capture their own expenses, and keep their banking details — with a
 * hold on payouts until the agency verifies an owner-made bank change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('managed_landlords', 'user_id')) Schema::table('managed_landlords', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->after('agency_id')->constrained('users')->nullOnDelete();
            $t->timestamp('invited_at')->nullable()->after('user_id');
            // Quotes at or below this total don't need the owner's approval (null = every quote does).
            $t->decimal('approval_limit', 12, 2)->nullable()->after('phone');
            $t->timestamp('bank_changed_at')->nullable();      // changed by the owner in the portal
            $t->timestamp('bank_verified_at')->nullable();     // checked by the agency
            $t->string('bank_confirmation_path')->nullable();  // private disk
            $t->string('bank_confirmation_name', 160)->nullable();
        });

        if (! Schema::hasColumn('maintenance_quotes', 'owner_status')) Schema::table('maintenance_quotes', function (Blueprint $t) {
            $t->string('owner_status', 12)->nullable();        // pending | approved | declined
            $t->timestamp('owner_sent_at')->nullable();
            $t->timestamp('owner_decided_at')->nullable();
            $t->text('owner_comment')->nullable();
        });

        if (! Schema::hasTable('owner_expenses')) Schema::create('owner_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('managed_landlord_id')->constrained('managed_landlords')->cascadeOnDelete();
            $t->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $t->string('category', 30);
            $t->string('description', 200)->nullable();
            $t->decimal('amount', 12, 2);
            $t->date('incurred_on');
            $t->string('receipt_path')->nullable();            // private disk
            $t->string('receipt_name', 160)->nullable();
            $t->timestamps();
            $t->index(['managed_landlord_id', 'incurred_on']);
        });

        // The new role on users and invitations.
        Schema::table('users', function (Blueprint $t) {
            $t->enum('role', ['super_admin', 'agency_admin', 'agent', 'landlord', 'tenant', 'contractor', 'owner'])->change();
        });
        Schema::table('invitations', function (Blueprint $t) {
            $t->enum('role', ['agent', 'tenant', 'landlord', 'contractor', 'owner'])->change();
        });

        // Owner ↔ agent / agency message threads.
        Schema::table('conversations', function (Blueprint $t) {
            $t->enum('type', ['agency_agent', 'landlord_tenant', 'landlord_contractor', 'agency_tenant', 'agent_lead', 'agent_contractor', 'agency_contractor', 'owner_agent'])->change();
        });

        // The Spatie role (the seeder does this on fresh installs).
        if (Schema::hasTable('roles') && ! DB::table('roles')->where('name', 'owner')->where('guard_name', 'web')->exists()) {
            DB::table('roles')->insert(['name' => 'owner', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->enum('type', ['agency_agent', 'landlord_tenant', 'landlord_contractor', 'agency_tenant', 'agent_lead', 'agent_contractor', 'agency_contractor'])->change();
        });
        Schema::dropIfExists('owner_expenses');
        Schema::table('maintenance_quotes', function (Blueprint $t) {
            $t->dropColumn(['owner_status', 'owner_sent_at', 'owner_decided_at', 'owner_comment']);
        });
        Schema::table('managed_landlords', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['invited_at', 'approval_limit', 'bank_changed_at', 'bank_verified_at', 'bank_confirmation_path', 'bank_confirmation_name']);
        });
    }
};
