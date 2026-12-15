<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * tracks (provider, provider_id): the tracks of a local track (moderation usage count, deletion) were found by
     * reading the whole tracks table. local_tracks: the moderation list sorts by date and filters by uploader.
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->index(['provider', 'provider_id']);
        });

        Schema::table('local_tracks', function (Blueprint $table) {
            $table->index('created_at');
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropIndex(['provider', 'provider_id']);
        });

        Schema::table('local_tracks', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['user_id']);
        });
    }
};
