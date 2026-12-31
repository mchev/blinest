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
        Schema::table('track_suggestions', function (Blueprint $table) {
            $table->string('rejection_reason', 32)->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('track_suggestions', function (Blueprint $table) {
            $table->dropColumn('rejection_reason');
        });
    }
};
