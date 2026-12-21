<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The language of the daily challenge reminder email; null while the player has not asked for it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('daily_reminder_locale', 5)->nullable()->after('player_level');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('daily_reminder_locale');
        });
    }
};
