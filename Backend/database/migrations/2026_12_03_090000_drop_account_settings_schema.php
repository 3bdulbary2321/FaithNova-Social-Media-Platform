<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The member Settings section was removed. Databases that ran its migrations still hold its table and column.
 */
return new class extends Migration
{
    /**
     * Drop the Settings table and column, and forget the removed migrations so migrate:status stays accurate.
     */
    public function up(): void
    {
        Schema::dropIfExists('account_verification_codes');

        if (Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('notification_preferences');
            });
        }

        DB::table('migrations')->whereIn('migration', [
            '2026_12_02_090000_create_account_verification_codes_table',
            '2026_12_02_090001_add_notification_preferences_to_users_table',
        ])->delete();
    }

    /**
     * Reverse the migrations. The Settings section is gone, so there is nothing to restore.
     */
    public function down(): void
    {
        //
    }
};
