<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cricket_api_matches', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 40)->unique();
            $table->string('home_team', 120)->nullable();
            $table->string('away_team', 120)->nullable();
            $table->string('home_team_key', 40)->nullable();
            $table->string('away_team_key', 40)->nullable();
            $table->string('league_name', 160)->nullable();
            $table->string('league_key', 40)->nullable();
            $table->string('event_type', 40)->nullable();
            $table->string('event_status', 80)->nullable();
            $table->string('event_status_info', 255)->nullable();
            $table->string('event_live', 8)->nullable();
            $table->date('event_date_start')->nullable();
            $table->string('event_time', 16)->nullable();
            $table->string('toss', 255)->nullable();
            $table->string('stadium', 255)->nullable();
            $table->string('home_service', 40)->nullable();
            $table->string('away_service', 40)->nullable();
            $table->string('home_final', 80)->nullable();
            $table->string('away_final', 80)->nullable();
            $table->string('home_rr', 20)->nullable();
            $table->string('away_rr', 20)->nullable();
            $table->string('batting_team', 120)->nullable();
            $table->string('bowling_team', 120)->nullable();
            $table->string('current_innings', 120)->nullable();
            $table->string('extras_text', 120)->nullable();
            $table->json('innings')->nullable();
            $table->json('market_innings')->nullable();
            $table->json('recent_posts')->nullable();
            $table->json('latest_wicket')->nullable();
            $table->json('players')->nullable();
            $table->boolean('market_ready')->default(false);
            $table->boolean('commentary_ahead')->default(false);
            $table->boolean('completed')->default(false);
            $table->boolean('stale')->default(false);
            $table->unsignedTinyInteger('absent_polls')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->index(['completed', 'fetched_at']);
        });

        Schema::create('cricket_api_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 40);
            $table->string('innings', 120);
            $table->string('overs', 20)->nullable();
            $table->string('balls', 8)->nullable();
            $table->string('ended', 16)->nullable();
            $table->unsignedSmallInteger('runs')->nullable();
            $table->string('runs_raw', 16)->nullable();
            $table->text('post')->nullable();
            $table->boolean('uncertain')->default(false);
            $table->string('fingerprint', 64)->unique();
            $table->timestamps();

            $table->index('event_key');
        });

        Schema::create('cricket_api_wickets', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 40);
            $table->string('innings', 120);
            $table->string('fall', 40)->nullable();
            $table->string('bowler', 120)->nullable();
            $table->string('batsman', 255)->nullable();
            $table->string('score', 40)->nullable();
            $table->string('fingerprint', 64)->unique();
            $table->timestamps();

            $table->index('event_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cricket_api_wickets');
        Schema::dropIfExists('cricket_api_deliveries');
        Schema::dropIfExists('cricket_api_matches');
    }
};
