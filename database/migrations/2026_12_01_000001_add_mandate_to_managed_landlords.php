<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agency "Property Owners" (managed_landlords): the mandate the owner gave
 * the agency — what for (rental management, letting only, sale), sole or
 * open, and when it runs out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_landlords', function (Blueprint $t) {
            $t->string('mandate_type', 20)->nullable()->after('phone');   // rental_management | letting_only | sale | sale_and_rental
            $t->string('mandate_kind', 10)->nullable()->after('mandate_type'); // sole | open
            $t->date('mandate_start')->nullable()->after('mandate_kind');
            $t->date('mandate_end')->nullable()->after('mandate_start');
        });
    }

    public function down(): void
    {
        Schema::table('managed_landlords', function (Blueprint $t) {
            $t->dropColumn(['mandate_type', 'mandate_kind', 'mandate_start', 'mandate_end']);
        });
    }
};
