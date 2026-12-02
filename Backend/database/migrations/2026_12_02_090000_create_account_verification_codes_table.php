<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Emailed one-time codes that confirm sensitive account changes: a new password, a new email address
     * or deleting the account. A member has at most one waiting code per kind of change.
     */
    public function up(): void
    {
        Schema::create('account_verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->string('new_email')->nullable();
            $table->string('code_hash');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('code_expires_at');
            $table->timestamp('code_sent_at');
            $table->timestamps();

            $table->unique(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_verification_codes');
    }
};
