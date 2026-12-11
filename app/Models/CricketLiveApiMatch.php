<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CricketLiveApiMatch extends Model
{
    protected $table = 'cricket_live_api_matches';

    protected $fillable = [
        'match_id', 'label', 'team1', 'team2', 'format', 'venue', 'start_time', 'series',
        'status', 'status_group', 'status_label', 'play_state', 'score_text',
        'innings', 'commentary', 'squads',
        'market_ready', 'completed', 'stale', 'absent_polls', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'match_id' => 'integer',
            'start_time' => 'datetime',
            'innings' => 'array',
            'commentary' => 'array',
            'squads' => 'array',
            'market_ready' => 'boolean',
            'completed' => 'boolean',
            'stale' => 'boolean',
            'absent_polls' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }

    /**
     * Prefixed so a cricketliveapi id can never be mistaken for a Cricbuzz or
     * API-Cricket id in the shared board and market tables.
     */
    public function providerMatchId(): string
    {
        return 'cl-'.$this->match_id;
    }
}
