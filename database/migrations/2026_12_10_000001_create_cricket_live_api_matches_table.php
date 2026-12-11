<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cricket_live_api_matches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('match_id')->unique();
            $table->string('label', 160)->nullable();
            $table->string('team1', 120)->nullable();
            $table->string('team2', 120)->nullable();
            $table->string('format', 40)->nullable();
            $table->string('venue', 160)->nullable();
            $table->string('series', 160)->nullable();
            $table->string('status', 100)->nullable();
            $table->string('status_group', 20)->default('live');
            $table->string('status_label', 60)->nullable();
            $table->string('play_state', 20)->nullable();
            $table->string('score_text', 60)->nullable();
            $table->json('innings')->nullable();
            $table->json('commentary')->nullable();
            $table->json('squads')->nullable();
            $table->boolean('market_ready')->default(false);
            $table->boolean('completed')->default(false);
            $table->boolean('stale')->default(false);
            $table->unsignedTinyInteger('absent_polls')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->index(['completed', 'fetched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cricket_live_api_matches');
    }
};
