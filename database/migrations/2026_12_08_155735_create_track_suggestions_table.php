<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('track_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16)->default('user');
            $table->string('kind', 16);
            $table->string('status', 24)->default('pending');
            $table->text('body')->nullable();
            $table->string('query')->nullable();
            $table->string('provider', 32)->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->string('provider_url')->nullable();
            $table->string('artist_name')->nullable();
            $table->string('track_name')->nullable();
            $table->string('album_name')->nullable();
            $table->string('artwork_url', 512)->nullable();
            $table->unsignedInteger('popularity')->nullable();
            $table->unsignedSmallInteger('release_year')->nullable();
            $table->unsignedTinyInteger('match_score')->nullable();
            $table->string('match_key', 191)->nullable();
            $table->unsignedInteger('requests_count')->default(1);
            $table->json('checks')->nullable();
            $table->foreignId('track_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->char('legacy_key', 40)->nullable()->unique();
            $table->timestamps();

            $table->unique(['room_id', 'match_key']);
            $table->index(['status', 'kind', 'room_id']);
        });

        Schema::create('track_suggestion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('track_suggestion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['track_suggestion_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('track_suggestion_requests');
        Schema::dropIfExists('track_suggestions');
    }
};
