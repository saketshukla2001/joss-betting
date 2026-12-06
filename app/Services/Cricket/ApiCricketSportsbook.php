<?php

namespace App\Services\Cricket;

use App\Models\ApiCricketMatch;
use App\Models\CricketProviderLink;
use App\Models\MatchGame;
use App\Models\Sport;
use App\Support\PlayState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Opens the existing sportsbook match page for an API-Cricket event.
 * The match-winner market uses the normal bet slip and is not auto-settled.
 */
final class ApiCricketSportsbook
{
    /**
     * @param  Collection<int, ApiCricketMatch>  $matches
     * @return array<string, MatchGame>
     */
    public function ensure(Collection $matches): array
    {
        $games = [];

        foreach ($matches as $match) {
            $games[$match->providerMatchId()] = $this->ensureOne($match);
        }

        return $games;
    }

    public function ensureOne(ApiCricketMatch $match): MatchGame
    {
        $providerId = $match->providerMatchId();
        $status = $this->status($match);
        $game = $this->findGame($match, $providerId);

        if (! $game) {
            $sport = Sport::firstOrCreate(
                ['slug' => 'cricket'],
                ['name' => 'Cricket', 'icon' => '🏏', 'active' => true, 'sort_order' => 2]
            );

            $game = MatchGame::create([
                'sport_id' => $sport->id,
                'league' => mb_substr($match->league_name ?: 'Cricket', 0, 120),
                'home_team' => mb_substr($match->home_team ?: 'Home', 0, 120),
                'away_team' => mb_substr($match->away_team ?: 'Away', 0, 120),
                'start_time' => $this->startTime($match),
                'status' => $status,
                'featured' => false,
                'provider' => 'api_cricket',
                'provider_match_id' => $providerId,
            ]);
        } elseif (! in_array($game->status, ['settled'], true) || $status === 'cancelled') {
            $game->update([
                'league' => mb_substr($match->league_name ?: $game->league, 0, 120),
                'status' => $status,
                'start_time' => $this->startTime($match),
            ]);
        }

        CricketProviderLink::firstOrCreate(
            ['provider' => 'api_cricket', 'provider_match_id' => $providerId],
            ['match_id' => $game->id]
        );

        $this->ensureWinnerMarket($game->fresh(), $status);

        return $game->fresh();
    }

    private function findGame(ApiCricketMatch $match, string $providerId): ?MatchGame
    {
        $link = CricketProviderLink::where('provider', 'api_cricket')
            ->where('provider_match_id', $providerId)
            ->first();

        if ($link?->match) {
            return $link->match;
        }

        return MatchGame::query()
            ->where('provider', 'api_cricket')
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

    private function status(ApiCricketMatch $match): string
    {
        $raw = strtolower((string) $match->event_status);

        if (str_contains($raw, 'cancel')) {
            return 'cancelled';
        }

        $play = PlayState::classify($match->event_status);

        if ($play === PlayState::UNKNOWN) {
            $play = PlayState::classify($match->event_status_info);
        }

        if ($match->completed || $play === PlayState::COMPLETED) {
            return 'settled';
        }

        if ($play === PlayState::UPCOMING || (string) $match->event_live === '0') {
            return 'upcoming';
        }

        return 'live';
    }

    private function startTime(ApiCricketMatch $match): Carbon
    {
        $date = $match->event_date_start?->toDateString() ?: now()->toDateString();
        $time = is_string($match->event_time) && preg_match('/^\d{2}:\d{2}/', $match->event_time)
            ? substr($match->event_time, 0, 5)
            : '00:00';

        return Carbon::parse($date.' '.$time);
    }
}
