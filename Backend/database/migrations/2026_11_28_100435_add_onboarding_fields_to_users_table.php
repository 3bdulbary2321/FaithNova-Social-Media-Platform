<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('institution', 150)->nullable()->after('bio');
            $table->string('referral_source', 50)->nullable()->after('institution');
            $table->timestamp('onboarded_at')->nullable()->after('referral_source');
        });

        // Members who joined before onboarding existed should not be sent through it.
        DB::table('users')->update(['onboarded_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['institution', 'referral_source', 'onboarded_at']);
        });
    }
};
