<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Only nullable or defaulted columns are added so MySQL 8 can use an instant ALTER on the large tracks table.
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->unsignedInteger('stat_players')->default(0);
            $table->unsignedInteger('stat_finds')->default(0);
            $table->boolean('difficulty_manual')->default(false);
            $table->timestamp('quality_reviewed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropColumn(['stat_players', 'stat_finds', 'difficulty_manual', 'quality_reviewed_at']);
        });
    }
};
