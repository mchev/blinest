<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tracks a moderator removed by hand, so nobody adds them back unknowingly (tracks themselves are hard-deleted).
     */
    public function up(): void
    {
        Schema::create('playlist_track_removals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('provider_id', 191);
            $table->string('artist_name')->nullable();
            $table->string('track_name')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['playlist_id', 'provider', 'provider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playlist_track_removals');
    }
};
