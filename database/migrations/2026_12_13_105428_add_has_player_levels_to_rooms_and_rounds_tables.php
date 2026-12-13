<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The round keeps its own copy of the room option: switching it never changes a round already playing.
     */
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('has_player_levels')->default(false);
        });

        Schema::table('rounds', function (Blueprint $table) {
            $table->boolean('has_player_levels')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('has_player_levels');
        });

        Schema::table('rounds', function (Blueprint $table) {
            $table->dropColumn('has_player_levels');
        });
    }
};
