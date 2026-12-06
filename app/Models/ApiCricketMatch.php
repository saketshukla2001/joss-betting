<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCricketMatch extends Model
{
    protected $table = 'cricket_api_matches';

    protected $fillable = [
        'event_key', 'home_team', 'away_team', 'home_team_key', 'away_team_key',
        'league_name', 'league_key', 'event_type', 'event_status', 'event_status_info',
        'event_live', 'event_date_start', 'event_time', 'toss', 'stadium',
        'home_service', 'away_service', 'home_final', 'away_final', 'home_rr', 'away_rr',
        'batting_team', 'bowling_team', 'current_innings', 'extras_text',
        'innings', 'market_innings', 'recent_posts', 'latest_wicket', 'players',
        'market_ready', 'commentary_ahead', 'completed', 'stale', 'absent_polls', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'event_date_start' => 'date',
            'innings' => 'array',
            'market_innings' => 'array',
            'recent_posts' => 'array',
            'latest_wicket' => 'array',
            'players' => 'array',
            'market_ready' => 'boolean',
            'commentary_ahead' => 'boolean',
            'completed' => 'boolean',
            'stale' => 'boolean',
            'absent_polls' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }

    public function providerMatchId(): string
    {
        return 'ac-'.$this->event_key;
    }
}
