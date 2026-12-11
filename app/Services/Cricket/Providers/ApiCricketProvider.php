<?php

namespace App\Services\Cricket\Providers;

use App\Models\ApiCricketMatch;
use App\Models\MatchGame;
use App\Services\Cricket\Markets\OverClock;
use App\Support\PlayState;

/**
 * Maps stored API-Cricket rows into the scoreboard shape the existing market
 * cycle already understands. Ball-by-ball markets stay off: the provider's
 * commentary fields do not identify legal deliveries or extras.
 */
final class ApiCricketProvider
{
    /**
     * Rows for settlement. Incomplete scores are omitted so the existing
     * lifecycle suspends those markets instead of reading a partial total.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        return $this->matches()->map(fn (ApiCricketMatch $match) => $this->row($match, true))->all();
    }

    /**
     * Rows for the public board, including commentary text.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cards(): array
    {
        $matches = $this->matches();
        $games = app(\App\Services\Cricket\ApiCricketSportsbook::class)->ensure($matches);

        return $matches->map(fn (ApiCricketMatch $match) => $this->row($match, false, $games[$match->providerMatchId()] ?? null))->all();
    }

    /**
     * @return \Illuminate\Support\Collection<int, ApiCricketMatch>
     */
    private function matches()
    {
        if (! setting_enabled('cricket_api_cricket_enabled', true)) {
            return collect();
        }

        return ApiCricketMatch::query()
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
    private function row(ApiCricketMatch $match, bool $forMarkets, ?MatchGame $game = null): array
    {
        $ready = $match->market_ready && is_array($match->market_innings) && $match->market_innings !== [];
        $display = is_array($match->innings) ? $match->innings : [];
        $posts = array_values(array_filter(
            is_array($match->recent_posts) ? $match->recent_posts : [],
            fn ($post) => is_array($post)
                && str_contains((string) ($post['post'] ?? ''), ' ')
                && OverClock::parse($post['overs'] ?? null) !== null
        ));
        $latest = $posts[0] ?? null;
        $statusInfo = $this->publicText($match->event_status_info);
        $play = PlayState::classify($match->event_status);

        if ($play === PlayState::UNKNOWN) {
            $play = PlayState::classify($match->event_status_info);
        }

        $cancelled = str_contains(strtolower((string) $match->event_status), 'cancel');
        $completed = (bool) $match->completed || $play === PlayState::COMPLETED || $cancelled;
        $notPlaying = (string) $match->event_live === '0' && ! $completed;
        $stale = (bool) $match->stale || (! $ready && ! $completed);
        $kind = $completed ? 'result' : (($play === PlayState::UPCOMING || $notPlaying) ? 'upcoming' : 'live');

        return [
            'id' => $match->providerMatchId(),
            'provider' => 'api_cricket',
            'source' => 'api-cricket',
            'label' => trim(($match->home_team ?: 'Home').' vs '.($match->away_team ?: 'Away')),
            'team1' => $match->home_team,
            'team2' => $match->away_team,
            'kind' => $kind,
            'status_group' => $completed ? 'completed' : ($kind === 'upcoming' ? 'upcoming' : 'live'),
            'status' => $match->event_status,
            'status_raw' => $statusInfo ?: $match->event_status,
            'status_label' => $match->event_status ?: ($kind === 'upcoming' ? 'Upcoming' : ($kind === 'result' ? 'Result' : 'Live')),
            'play_state' => $play,
            'series' => $match->league_name ?: 'Cricket',
            'format' => $match->event_type,
            'venue' => $match->stadium,
            'stale' => $forMarkets ? $stale : (bool) $match->stale,
            'ball_feed' => false,
            'balls' => null,
            'batting_team' => $match->batting_team,
            'bowling_team' => $match->bowling_team,
            'current_over' => is_array($latest) ? ($latest['overs'] ?? null) : null,
            'current_ball' => is_array($latest) ? ($latest['balls'] ?? null) : null,
            'commentary' => array_values(array_filter(array_map(
                fn ($post) => is_array($post) ? ($post['post'] ?? null) : null,
                $posts
            ))),
            'latest_wicket' => $match->latest_wicket,
            'extras_text' => $match->extras_text,
            'crr' => $this->rate($match->batting_team, $match->home_team, $match->home_rr, $match->away_rr),
            // Provider-published totals. Display only: the market cycle keeps
            // reading `innings`, which must stay verified.
            'home_final' => $match->home_final,
            'away_final' => $match->away_final,
            'home_team' => $match->home_team,
            'away_team' => $match->away_team,
            'innings' => $forMarkets ? ($ready ? $match->market_innings : []) : $display,
            'fetched_at' => optional($match->fetched_at)->toIso8601String(),
            'url' => $game ? route('matches.show', $game) : route('cricket.index'),
            'error' => $ready ? null : 'API-Cricket has not published a verified runs, wickets and overs total for every innings.',
        ];
    }

    private function publicText(?string $value): ?string
    {
        if ($value === null || str_contains($value, '{{')) {
            return null;
        }

        return $value;
    }

    private function rate(?string $batting, ?string $home, ?string $homeRate, ?string $awayRate): ?string
    {
        $rate = $batting !== null && $home !== null && strcasecmp($batting, $home) === 0 ? $homeRate : $awayRate;

        if (! is_string($rate) || ! is_numeric($rate)) {
            return null;
        }

        return $rate;
    }
}
