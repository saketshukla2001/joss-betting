<?php

namespace App\Services\Cricket;

use App\Models\ApiCricketDelivery;
use App\Models\ApiCricketMatch;
use App\Models\ApiCricketWicket;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Polls API-Cricket and stores match state plus delivery history.
 * One livescore request covers every in-play match. A repeated comment with
 * the same documented fields is ignored, so a ball is not stored twice.
 */
final class ApiCricketSync
{
    public function __construct(
        private ApiCricketClient $client,
        private ApiCricketParser $parser,
    ) {}

    /**
     * @return array{skipped: string|null, matches: int, deliveries: int, wickets: int, error: string|null}
     */
    public function run(bool $force = false): array
    {
        $summary = ['skipped' => null, 'matches' => 0, 'deliveries' => 0, 'wickets' => 0, 'error' => null];

        if (! setting_enabled('cricket_api_cricket_enabled', true)) {
            $summary['skipped'] = 'API-Cricket sync is turned off.';

            return $summary;
        }

        if (! $this->client->isConfigured()) {
            $summary['skipped'] = 'API-Cricket is not configured.';

            return $summary;
        }

        if (! Cache::add('api-cricket:sync-lock', 1, 50)) {
            $summary['skipped'] = 'API-Cricket sync is already running.';

            return $summary;
        }

        try {
            if (Cache::has('api-cricket:backoff')) {
                $summary['skipped'] = 'API-Cricket is in a rate-limit backoff.';
                $summary['error'] = 'rate_limited';

                return $summary;
            }

            $wait = max(30, (int) config('services.api_cricket.poll_seconds', 50));
            $last = (int) Cache::get('api-cricket:last-attempt', 0);

            if (! $force && $last > 0 && (now()->timestamp - $last) < $wait) {
                $summary['skipped'] = 'API-Cricket was polled recently.';

                return $summary;
            }

            Cache::put('api-cricket:last-attempt', now()->timestamp, 3600);

            $live = $this->client->livescore();

            if (! ($live['success'] ?? false)) {
                $this->markLiveStale();
                $summary['error'] = (string) ($live['error_code'] ?? 'request_failed');

                return $summary;
            }

            $events = $this->parser->events($live['result'] ?? null);
            $seen = [];

            foreach ($events as $event) {
                $counts = $this->store($event);
                $seen[$event['event_key']] = true;
                $summary['matches']++;
                $summary['deliveries'] += $counts['deliveries'];
                $summary['wickets'] += $counts['wickets'];
            }

            $this->markMissing($seen);
            $this->refreshEvents($seen, $summary);
        } catch (\Throwable $e) {
            Log::warning('API-Cricket sync failed', ['exception' => $e::class]);
            $summary['error'] = 'sync_failed';
        } finally {
            Cache::forget('api-cricket:sync-lock');
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{deliveries: int, wickets: int}
     */
    private function store(array $event): array
    {
        $match = ApiCricketMatch::updateOrCreate(
            ['event_key' => $event['event_key']],
            [
                'home_team' => $event['home_team'],
                'away_team' => $event['away_team'],
                'home_team_key' => $event['home_team_key'],
                'away_team_key' => $event['away_team_key'],
                'league_name' => $event['league_name'],
                'league_key' => $event['league_key'],
                'event_type' => $event['event_type'],
                'event_status' => $event['event_status'],
                'event_status_info' => $event['event_status_info'],
                'event_live' => $event['event_live'],
                'event_date_start' => $event['event_date_start'],
                'event_time' => $event['event_time'],
                'toss' => $event['toss'],
                'stadium' => $event['stadium'],
                'home_service' => $event['home_service'],
                'away_service' => $event['away_service'],
                'home_final' => $event['home_final'],
                'away_final' => $event['away_final'],
                'home_rr' => $event['home_rr'],
                'away_rr' => $event['away_rr'],
                'batting_team' => $event['batting_team'],
                'bowling_team' => $event['bowling_team'],
                'current_innings' => $event['current_innings'],
                'extras_text' => $event['extras_text'],
                'innings' => $event['innings'],
                'market_innings' => $event['market_innings'],
                'recent_posts' => $event['recent_posts'],
                'latest_wicket' => $event['latest_wicket'],
                'players' => $event['players'],
                'market_ready' => $event['market_ready'],
                'commentary_ahead' => $event['commentary_ahead'],
                'completed' => $event['completed'],
                'stale' => (bool) $event['commentary_ahead'] && ! $event['completed'],
                'absent_polls' => 0,
                'fetched_at' => now(),
            ]
        );

        app(ApiCricketSportsbook::class)->ensureOne($match);

        $deliveries = $this->insertNew(ApiCricketDelivery::class, $event['deliveries'] ?? [], [
            'event_key', 'innings', 'overs', 'balls', 'ended', 'runs', 'runs_raw', 'post', 'uncertain', 'fingerprint',
        ]);
        $wickets = $this->insertNew(ApiCricketWicket::class, $event['wickets'] ?? [], [
            'event_key', 'innings', 'fall', 'bowler', 'batsman', 'score', 'fingerprint',
        ]);

        unset($match);

        return ['deliveries' => $deliveries, 'wickets' => $wickets];
    }

    /**
     * @param  class-string  $model
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $columns
     */
    private function insertNew(string $model, array $rows, array $columns): int
    {
        if ($rows === []) {
            return 0;
        }

        $now = now();
        $payload = [];

        foreach ($rows as $row) {
            if (! is_array($row) || empty($row['fingerprint'])) {
                continue;
            }

            $record = ['created_at' => $now, 'updated_at' => $now];

            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $record[$column] = $column === 'uncertain' ? (int) (bool) $value : $value;
            }

            $payload[] = $record;
        }

        $inserted = 0;

        foreach (array_chunk($payload, 100) as $chunk) {
            $inserted += $model::query()->insertOrIgnore($chunk);
        }

        return $inserted;
    }

    /**
     * @param  array<string, bool>  $seen
     */
    private function markMissing(array $seen): void
    {
        ApiCricketMatch::query()
            ->where('completed', false)
            ->where(function ($query) {
                $query->whereNull('event_live')->orWhere('event_live', '!=', '1');
            })
            ->update(['stale' => false, 'absent_polls' => 0]);

        ApiCricketMatch::query()
            ->where('completed', false)
            ->where('event_live', '1')
            ->when($seen !== [], fn ($query) => $query->whereNotIn('event_key', array_keys($seen)))
            ->orderBy('id')
            ->each(function (ApiCricketMatch $match) {
                $match->absent_polls = min(255, (int) $match->absent_polls + 1);
                $match->stale = true;
                $match->save();
            });
    }

    /**
     * @param  array<string, bool>  $seen
     * @param  array{skipped: string|null, matches: int, deliveries: int, wickets: int, error: string|null}  $summary
     */
    private function refreshEvents(array $seen, array &$summary): void
    {
        $lookups = 0;

        if (Cache::add('api-cricket:events-slot', 1, max(60, (int) config('services.api_cricket.events_seconds', 300)))) {
            $today = now()->toDateString();
            $listed = $this->client->events($today, $today);

            if ($listed['success'] ?? false) {
                foreach ($this->parser->events($listed['result'] ?? null) as $event) {
                    if (isset($seen[$event['event_key']])) {
                        continue;
                    }

                    $counts = $this->store($event);
                    $seen[$event['event_key']] = true;
                    $summary['matches']++;
                    $summary['deliveries'] += $counts['deliveries'];
                    $summary['wickets'] += $counts['wickets'];
                }
            }
        }

        ApiCricketMatch::query()
            ->where('completed', false)
            ->where('absent_polls', '>=', 2)
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->each(function (ApiCricketMatch $match) use (&$lookups, &$summary, $seen) {
                if ($lookups >= 3 || isset($seen[$match->event_key])) {
                    return;
                }

                $date = optional($match->event_date_start)->toDateString() ?: now()->toDateString();
                $found = $this->client->events($date, $date, null, $match->event_key);
                $lookups++;

                if (! ($found['success'] ?? false)) {
                    return;
                }

                foreach ($this->parser->events($found['result'] ?? null) as $event) {
                    if ($event['event_key'] !== $match->event_key) {
                        continue;
                    }

                    $counts = $this->store($event);
                    $summary['matches']++;
                    $summary['deliveries'] += $counts['deliveries'];
                    $summary['wickets'] += $counts['wickets'];
                }
            });
    }

    private function markLiveStale(): void
    {
        ApiCricketMatch::query()
            ->where('completed', false)
            ->update(['stale' => true]);
    }
}
