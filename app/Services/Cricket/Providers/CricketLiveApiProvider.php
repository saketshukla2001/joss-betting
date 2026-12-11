<?php

namespace App\Services\Cricket\Providers;

use App\Models\CricketLiveApiMatch;
use App\Models\MatchGame;
use App\Services\Cricket\CricketLiveApiSportsbook;
use App\Support\CricketStatus;
use App\Support\PlayState;

/**
 * Maps stored cricketliveapi.com rows into the scoreboard shape the existing
 * market cycle understands.
 *
 * Ball-by-ball markets stay off. The commentary endpoint returns display text
 * with an event label but no legal-delivery or extra flag, so no over clock can
 * be derived from it without inventing data.
 */
final class CricketLiveApiProvider
{
    /**
     * Rows for settlement. Incomplete scores are omitted so the lifecycle
     * suspends those markets instead of reading a partial total.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        return $this->matches()->map(fn (CricketLiveApiMatch $match) => $this->row($match, true))->all();
    }

    /**
     * Rows for the public board, including display commentary.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cards(): array
    {
        $matches = $this->matches();
        // Panels read MatchGame rows, so the card links to the real match page.
        $games = app(CricketLiveApiSportsbook::class)->ensure($matches);

        return $matches->map(fn (CricketLiveApiMatch $match) => $this->row(
            $match,
            false,
            $games[$match->providerMatchId()] ?? null
        ))->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, CricketLiveApiMatch>
     */
    private function matches()
    {
        if (! setting_enabled('cricket_live_api_enabled', false)) {
            return collect();
        }

        return CricketLiveApiMatch::query()
            ->where(function ($query) {
                $query->where('completed', false)
                    ->orWhere('updated_at', '>=', now()->subHours(12));
            })
            ->orderByDesc('fetched_at')
            ->limit(30)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(CricketLiveApiMatch $match, bool $forMarkets, ?MatchGame $game = null): array
    {
        $display = is_array($match->innings) ? array_values($match->innings) : [];
        // This table has no separate market_innings column: the stored innings is
        // already the verified one (market_ready is only true when every innings
        // carries runs, wickets and a legal over clock).
        $market = is_array($match->market_innings ?? null) && $match->market_innings !== []
            ? $match->market_innings
            : $display;
        $ready = $match->market_ready && $market !== [];
        $current = $display !== [] ? $display[array_key_last($display)] : null;
        $current = is_array($current) ? $current : null;
        $play = (string) ($match->play_state ?: PlayState::classify($match->status));
        $completed = (bool) $match->completed || $play === PlayState::COMPLETED;
        $kind = $completed
            ? 'result'
            : (($match->status_group ?? '') === CricketStatus::UPCOMING ? 'upcoming' : 'live');
        $stale = (bool) $match->stale || ($forMarkets && ! $ready && ! $completed);

        return [
            'id' => $match->providerMatchId(),
            'provider' => 'cricketliveapi',
            'source' => 'cricketliveapi',
            'label' => $match->label ?: trim(($match->team1 ?: 'Home').' vs '.($match->team2 ?: 'Away')),
            'team1' => $match->team1,
            'team2' => $match->team2,
            'kind' => $kind,
            'status_group' => $completed ? 'completed' : ($match->status_group ?: 'live'),
            'status' => $match->status,
            'status_raw' => $match->status,
            'status_label' => $match->status_label ?: ($kind === 'upcoming' ? 'Upcoming' : ($kind === 'result' ? 'Result' : 'Live')),
            'play_state' => $play,
            'series' => $match->series ?: 'Cricket',
            'format' => $match->format,
            'venue' => $match->venue,
            'stale' => $forMarkets ? $stale : (bool) $match->stale,
            'ball_feed' => false,
            'balls' => null,
            'batting_team' => is_array($current) ? ($current['team'] ?? null) : null,
            'bowling_team' => null,
            'current_over' => is_array($current) ? ($current['overs'] ?? null) : null,
            'current_ball' => null,
            'commentary' => $this->commentary($match),
            'latest_wicket' => null,
            'extras_text' => null,
            'crr' => null,
            'innings' => $forMarkets ? ($ready ? $market : []) : $display,
            'fetched_at' => optional($match->fetched_at)->toIso8601String(),
            'url' => $game ? route('matches.show', $game) : route('cricket.index'),
            'error' => $ready ? null : 'cricketliveapi has not published a verified runs, wickets and overs total for every innings.',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function commentary(CricketLiveApiMatch $match): array
    {
        $rows = is_array($match->commentary) ? $match->commentary : [];

        return array_values(array_filter(array_map(
            fn ($row) => is_array($row) ? trim((string) ($row['text'] ?? '')) : null,
            $rows
        ), fn ($text) => is_string($text) && $text !== ''));
    }
}
