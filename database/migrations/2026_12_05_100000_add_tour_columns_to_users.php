<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // "Don't show again" on the first-login tour, and when the person last finished it.
            $table->timestamp('tour_dismissed_at')->nullable();
            $table->timestamp('tour_completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['tour_dismissed_at', 'tour_completed_at']);
        });
    }
};
