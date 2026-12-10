<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Millisecond precision: a second-precision timestamp rounds the start by up to half a second,
     * which matters for the speed bonus.
     */
    public function up(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->timestamp('current_track_started_at', 3)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->timestamp('current_track_started_at')->nullable()->change();
        });
    }
};
