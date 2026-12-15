<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The answer types that get the player level assists (first letters, multiple choice), main one first.
     * null: artist then title. The round keeps its own copy, like has_player_levels.
     */
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->json('player_level_answer_types')->nullable()->after('has_player_levels');
        });

        Schema::table('rounds', function (Blueprint $table) {
            $table->json('player_level_answer_types')->nullable()->after('has_player_levels');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('player_level_answer_types');
        });

        Schema::table('rounds', function (Blueprint $table) {
            $table->dropColumn('player_level_answer_types');
        });
    }
};
