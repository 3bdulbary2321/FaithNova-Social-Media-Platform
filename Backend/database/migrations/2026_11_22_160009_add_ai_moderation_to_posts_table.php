<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedTinyInteger('ai_score')->nullable()->after('status');
            $table->text('ai_reason')->nullable()->after('ai_score');
            $table->timestamp('ai_checked_at')->nullable()->index()->after('ai_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['ai_checked_at']);
            $table->dropColumn(['ai_score', 'ai_reason', 'ai_checked_at']);
        });
    }
};
