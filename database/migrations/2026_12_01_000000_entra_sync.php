<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Microsoft 365 accounts found by the directory sync that are not on the platform yet,
        // waiting for an admin to place them in a group (or to ignore them).
        Schema::create('entra_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('microsoft_id')->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('upn')->nullable();
            $table->string('job_title')->nullable();
            $table->string('department_hint')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Set only when the sync deactivated someone, so it re-activates only those it deactivated.
            $table->timestamp('deactivated_by_sync_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('deactivated_by_sync_at'));
        Schema::dropIfExists('entra_candidates');
    }
};
