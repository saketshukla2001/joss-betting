<?php

namespace App\Http\Controllers;

use App\Models\ApiCricketMatch;
use App\Models\CricketLiveApiMatch;
use App\Models\CricketMarketRule;
use App\Models\MatchGame;
use App\Services\Cricket\CricketBoard;
use App\Services\Cricket\Demo\DemoMatchSimulator;
use App\Services\Cricket\Markets\MatchStateFactory;
use App\Services\Cricket\Providers\ApiCricketProvider;
use App\Services\Cricket\Providers\CricketLiveApiProvider;
use Illuminate\Http\JsonResponse;

/**
 * Score and market status for the pages that already poll this app.
 * Built from the database and the cached board. It does not call Cricbuzz.
 */
class CricketMarketFeedController extends Controller
{
    public function __invoke(MatchStateFactory $states): JsonResponse
    {
        $cached = app(CricketBoard::class)->remembered();
        $scores = [];
        $groups = [
            'live' => $cached['live'] ?? [],
            'upcoming' => $cached['upcoming'] ?? [],
            'results' => $cached['results'] ?? [],
        ];

        foreach (app(DemoMatchSimulator::class)->boardRows() as $row) {
            $groups[$row['kind'] ?? 'live'][] = $row;
        }

        foreach (app(ApiCricketProvider::class)->cards() as $row) {
            $kind = $row['kind'] ?? 'live';
            $groups[$kind === 'result' ? 'results' : ($kind === 'upcoming' ? 'upcoming' : 'live')][] = $row;
        }

        foreach (app(CricketLiveApiProvider::class)->cards() as $row) {
            $kind = $row['kind'] ?? 'live';
            $groups[$kind === 'result' ? 'results' : ($kind === 'upcoming' ? 'upcoming' : 'live')][] = $row;
        }

        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                if (! is_array($row) || ! isset($row['id'])) {
                    continue;
                }

                $state = $states->fromBoardRow($row);
                $shown = null;

                if ($state === null && in_array($row['provider'] ?? '', ['api_cricket', 'cricketliveapi'], true) && is_array($row['innings'] ?? null) && $row['innings'] !== []) {
                    $shown = $row['innings'][array_key_last($row['innings'])];
                    $shown = is_array($shown) ? $shown : null;
                }

                $scores[(string) $row['id']] = $state ?? [
                    'label' => $row['label'] ?? null,
                    'status_raw' => $row['status_raw'] ?? ($row['status'] ?? null),
                    'runs' => $shown['runs'] ?? null,
                    'wickets' => $shown['wickets'] ?? null,
                    'overs' => $shown['overs'] ?? null,
                    'innings' => null,
                    'batting_team' => $row['batting_team'] ?? null,
                    'home_final' => $row['home_final'] ?? null,
                    'away_final' => $row['away_final'] ?? null,
                    'home_team' => $row['home_team'] ?? $row['team1'] ?? null,
                    'away_team' => $row['away_team'] ?? $row['team2'] ?? null,
                    'stale' => (bool) ($row['stale'] ?? true),
                ];
            }
        }

        $rules = CricketMarketRule::with(['market.selections', 'market.match'])
            ->whereHas('market')
            ->where(function ($query) {
                $query->whereIn('phase', ['open', 'awaiting'])
                    ->orWhere('updated_at', '>=', now()->subHours(6));
            })
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        $matches = [];

        foreach ($rules as $rule) {
            $match = MatchGame::withoutGlobalScope('real_money')->find($rule->market->match_id);

            if (! $match) {
                continue;
            }

            $key = (string) $match->id;
            $score = $scores[$rule->provider_match_id] ?? ($rule->snapshot['last'] ?? []);

            if (! isset($matches[$key])) {
                $matches[$key] = [
                    'match_id' => $match->id,
                    'provider_match_id' => $rule->provider_match_id,
                    'label' => $match->label,
                    'batting_team' => $score['batting_team'] ?? $rule->batting_team,
                    'runs' => $score['runs'] ?? null,
                    'wickets' => $score['wickets'] ?? null,
                    'overs' => $score['overs'] ?? null,
                    'innings' => $score['innings'] ?? $rule->innings,
                    'status' => $match->provider === 'demo'
                        ? 'LIVE DEMO'
                        : ($score['status_raw'] ?? $score['status'] ?? $match->status_label),
                    'demo' => $match->provider === 'demo',
                    'stale' => $match->provider === 'demo' ? false : (bool) ($score['stale'] ?? ($cached['missing'] ?? false)),
                    'markets' => [],
                ];
            }

            $yes = $rule->market->selections->firstWhere('result_key', 'yes');
            $no = $rule->market->selections->firstWhere('result_key', 'no');

            $matches[$key]['markets'][] = [
                'id' => $rule->market->id,
                'name' => $rule->market->name,
                'status' => $rule->market->status,
                'phase' => $rule->phase,
                'yes_odds' => $yes ? number_format((float) $yes->odds, 2, '.', '') : null,
                'no_odds' => $no ? number_format((float) $no->odds, 2, '.', '') : null,
            ];
        }

        // Every cricket card polls this feed for its score, not only the matches
        // that happen to carry an AI Yes/No rule. Without this, a normal card
        // stays on the placeholder text forever.
        $cricket = MatchGame::withoutGlobalScope('real_money')
            ->whereIn('status', ['live', 'upcoming'])
            ->whereIn('provider', ['cricbuzz', 'api_cricket', 'cricketliveapi', 'demo'])
            ->orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")
            ->orderBy('start_time')
            ->limit(60)
            ->get();

        foreach ($cricket as $game) {
            $key = (string) $game->id;

            if (isset($matches[$key])) {
                continue;
            }

            $providerId = (string) $game->provider_match_id;
            $score = $scores[$providerId] ?? $this->storedScore($game, $providerId);

            $matches[$key] = [
                'match_id' => $game->id,
                'provider_match_id' => $game->provider_match_id,
                'label' => $game->label,
                'batting_team' => $score['batting_team'] ?? null,
                'runs' => $score['runs'] ?? null,
                'wickets' => $score['wickets'] ?? null,
                'overs' => $score['overs'] ?? null,
                'home_final' => $score['home_final'] ?? null,
                'away_final' => $score['away_final'] ?? null,
                'home_team' => $score['home_team'] ?? $game->home_team,
                'away_team' => $score['away_team'] ?? $game->away_team,
                'innings' => $score['innings'] ?? null,
                'status' => $game->provider === 'demo'
                    ? 'LIVE DEMO'
                    : ($score['status_raw'] ?? $score['status'] ?? $game->status_label ?? ($game->status === 'live' ? 'Live' : 'Upcoming')),
                'demo' => $game->provider === 'demo',
                'stale' => $game->provider === 'demo' ? false : (bool) ($score['stale'] ?? ($cached['missing'] ?? false)),
                'markets' => [],
            ];
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'matches' => array_values($matches),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Direct read of the stored provider row. Used when the match falls outside
     * the card window, so every card still shows what the provider published.
     *
     * @return array<string, mixed>
     */
    private function storedScore(MatchGame $game, string $providerId): array
    {
        if ($game->provider === 'api_cricket' && str_starts_with($providerId, 'ac-')) {
            $row = ApiCricketMatch::where('event_key', substr($providerId, 3))->first();

            if ($row) {
                return [
                    'home_final' => $row->home_final,
                    'away_final' => $row->away_final,
                    'home_team' => $row->home_team,
                    'away_team' => $row->away_team,
                    'batting_team' => $row->batting_team,
                    'status_raw' => $row->event_status,
                    'stale' => (bool) $row->stale,
                ];
            }
        }

        if ($game->provider === 'cricketliveapi' && str_starts_with($providerId, 'cl-')) {
            $row = CricketLiveApiMatch::where('match_id', (int) substr($providerId, 3))->first();

            if ($row) {
                return [
                    'home_team' => $row->team1,
                    'away_team' => $row->team2,
                    'batting_team' => null,
                    'status_raw' => $row->status_label ?: $row->status,
                    'stale' => (bool) $row->stale,
                ];
            }
        }

        return [];
    }
}
