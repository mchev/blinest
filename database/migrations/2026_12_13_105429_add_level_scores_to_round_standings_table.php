<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * In a round with player levels, total_score holds the raw score (ELO and room rankings),
     * game_score the points with the rule multipliers (podium and per-level rankings).
     */
    public function up(): void
    {
        Schema::table('round_standings', function (Blueprint $table) {
            $table->decimal('game_score', 10, 2)->nullable()->comment('Points du jeu avec multiplicateurs (rounds avec niveaux)');
            $table->unsignedTinyInteger('player_level')->nullable()->comment('Niveau joué pendant le round (rounds avec niveaux)');
            $table->index(['room_id', 'player_level', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('round_standings', function (Blueprint $table) {
            $table->dropIndex(['room_id', 'player_level', 'created_at']);
            $table->dropColumn(['game_score', 'player_level']);
        });
    }
};
