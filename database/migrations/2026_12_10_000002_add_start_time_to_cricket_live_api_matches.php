<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cricket_live_api_matches', function (Blueprint $table) {
            // Only the schedule endpoint publishes a kick-off time; live rows
            // fall back to the moment the match was first seen.
            $table->timestamp('start_time')->nullable()->after('venue');
            $table->index('start_time');
        });
    }

    public function down(): void
    {
        Schema::table('cricket_live_api_matches', function (Blueprint $table) {
            $table->dropIndex(['start_time']);
            $table->dropColumn('start_time');
        });
    }
};
