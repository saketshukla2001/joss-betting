<?php

namespace App\Services\Cricket;

use App\Models\CricketLiveApiMatch;
use App\Models\CricketProviderLink;
use App\Models\MatchGame;
use App\Models\Sport;
use App\Support\PlayState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Opens the normal sportsbook page for a cricketliveapi.com match.
 *
 * Every panel (client dashboard, agent panel, admin match list) reads MatchGame
 * rows, so this is the bridge that makes a provider match visible there with a
 * real, bettable market. The match-winner market uses the ordinary bet slip and
 * is not auto-settled: settlement stays an explicit admin action.
 */
final class CricketLiveApiSportsbook
{
    /**
     * @param  Collection<int, CricketLiveApiMatch>  $matches
     * @return array<string, MatchGame> keyed by the prefixed provider id
     */
    public function ensure(Collection $matches): array
    {
        $games = [];

        foreach ($matches as $match) {
            $games[$match->providerMatchId()] = $this->ensureOne($match);
        }

        return $games;
    }

    public function ensureOne(CricketLiveApiMatch $match): MatchGame
    {
        $providerId = $match->providerMatchId();
        $status = $this->status($match);
        $game = $this->findGame($providerId);

        if (! $game) {
            $game = MatchGame::create([
                'sport_id' => $this->sport()->id,
                'league' => mb_substr($match->series ?: ($match->format ?: 'Cricket'), 0, 120),
                'home_team' => mb_substr($match->team1 ?: 'Home', 0, 120),
                'away_team' => mb_substr($match->team2 ?: 'Away', 0, 120),
                'start_time' => $status === 'live' ? $this->liveStart($match) : $this->startTime($match),
                'status' => $status,
                'featured' => false,
                'provider' => 'cricketliveapi',
                'provider_match_id' => $providerId,
            ]);
        } elseif ($game->status !== 'settled' || $status === 'cancelled') {
            $game->update([
                'league' => mb_substr($match->series ?: $game->league, 0, 120),
                'status' => $status,
                'start_time' => $this->nextStartTime($match, $game, $status),
            ]);
        }

        CricketProviderLink::firstOrCreate(
            ['provider' => 'cricketliveapi', 'provider_match_id' => $providerId],
            ['match_id' => $game->id]
        );

        $this->ensureWinnerMarket($game->fresh(), $status);

        return $game->fresh();
    }

    private function findGame(string $providerId): ?MatchGame
    {
        $link = CricketProviderLink::where('provider', 'cricketliveapi')
            ->where('provider_match_id', $providerId)
            ->first();

        if ($link?->match) {
            return $link->match;
        }

        return MatchGame::query()
            ->where('provider', 'cricketliveapi')
            ->where('provider_match_id', $providerId)
            ->first();
    }

    private function ensureWinnerMarket(MatchGame $game, string $status): void
    {
        if (! in_array($status, ['upcoming', 'live'], true)) {
            $market = $game->markets()->where('name', 'Match winner')->first();

            if ($market && ! in_array($market->status, ['settled', 'void'], true)) {
                $market->update(['status' => 'suspended']);
            }

            return;
        }

        $market = $game->markets()->where('name', 'Match winner')->first();

        if (! $market) {
            $market = $game->markets()->create([
                'name' => 'Match winner',
                'auto_settle' => false,
                'status' => 'open',
                'sort_order' => 1,
            ]);

            $odds = round((float) setting('cricket_ai_yes_odds', 1.85), 2);

            $market->selections()->createMany([
                ['name' => $game->home_team, 'result_key' => 'home', 'odds' => max(1.01, $odds), 'status' => 'active', 'sort_order' => 1],
                ['name' => $game->away_team, 'result_key' => 'away', 'odds' => max(1.01, $odds), 'status' => 'active', 'sort_order' => 2],
            ]);

            return;
        }

        if (in_array($market->status, ['settled', 'void'], true)) {
            return;
        }

        if ($market->status !== 'open') {
            $market->update(['status' => 'open']);
        }
    }

    private function sport(): Sport
    {
        return Sport::firstOrCreate(
            ['slug' => 'cricket'],
            ['name' => 'Cricket', 'icon' => '🏏', 'active' => true, 'sort_order' => 2]
        );
    }

    private function status(CricketLiveApiMatch $match): string
    {
        if (str_contains(strtolower((string) $match->status), 'cancel')) {
            return 'cancelled';
        }

        if ($match->completed || $match->play_state === PlayState::COMPLETED) {
            return 'settled';
        }

        if ($match->status_group === \App\Support\CricketStatus::UPCOMING) {
            return 'upcoming';
        }

        return 'live';
    }

    /**
     * A live match never keeps a stale kick-off time: the panels filter on it.
     */
    private function liveStart(CricketLiveApiMatch $match): Carbon
    {
        $stored = $match->start_time instanceof Carbon
            ? $match->start_time
            : ($match->fetched_at instanceof Carbon ? $match->fetched_at : now());

        return $stored->lt(now()->subHours(4)) ? now() : $stored;
    }

    private function startTime(CricketLiveApiMatch $match): Carbon
    {
        if ($match->start_time instanceof Carbon) {
            return $match->start_time;
        }

        return $match->fetched_at instanceof Carbon ? $match->fetched_at : now();
    }

    /**
     * The live endpoint publishes no kick-off time, and a Test can stay live for
     * days. The client dashboard only lists live matches starting within
     * `live_stale_hours`, so once a live row's stored time is a few hours old it
     * is pulled forward to now — otherwise an ongoing match silently drops out
     * of every panel. Scheduled fixtures keep their real time.
     */
    private function nextStartTime(CricketLiveApiMatch $match, MatchGame $game, string $status): Carbon
    {
        if ($match->start_time instanceof Carbon) {
            $stored = $match->start_time;
        } elseif ($game->start_time instanceof Carbon) {
            $stored = $game->start_time;
        } else {
            return now();
        }

        if ($status === 'live' && $stored->lt(now()->subHours(4))) {
            return now();
        }

        return $stored;
    }
}
