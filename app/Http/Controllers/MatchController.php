<?php

namespace App\Http\Controllers;

use App\Models\ApiCricketMatch;
use App\Models\CricketLiveApiMatch;
use App\Models\MatchGame;

class MatchController extends Controller
{
    public function show(int $match)
    {
        $match = MatchGame::withoutGlobalScope('real_money')->findOrFail($match);

        $match->load([
            'sport',
            'markets' => fn ($query) => $query->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'suspended' THEN 1 WHEN 'settled' THEN 2 ELSE 3 END")->orderBy('sort_order'),
            'markets.selections' => fn ($query) => $query->orderBy('sort_order'),
        ]);

        $related = MatchGame::with([
            'sport',
            'markets' => fn ($query) => $query->where('status', 'open')->orderBy('sort_order'),
            'markets.selections' => fn ($query) => $query->where('status', 'active')->orderBy('sort_order'),
        ])
            ->where('sport_id', $match->sport_id)
            ->where('id', '!=', $match->id)
            ->whereIn('status', ['upcoming', 'live'])
            ->orderBy('start_time')
            ->limit(4)
            ->get();

        $apiScore = null;

        if ($match->provider === 'api_cricket' && is_string($match->provider_match_id) && str_starts_with($match->provider_match_id, 'ac-')) {
            $apiScore = ApiCricketMatch::where('event_key', substr($match->provider_match_id, 3))->first();
        }

        $cricketLiveScore = null;

        if ($match->provider === 'cricketliveapi' && is_string($match->provider_match_id) && str_starts_with($match->provider_match_id, 'cl-')) {
            $cricketLiveScore = CricketLiveApiMatch::where('match_id', (int) substr($match->provider_match_id, 3))->first();
        }

        return view('matches.show', compact('match', 'related', 'apiScore', 'cricketLiveScore'));
    }
}
