<?php

namespace App\Services\Cricket;

use App\Models\CricketLiveApiMatch;
use App\Services\Cricket\Markets\OverClock;
use App\Support\CricketStatus;
use Illuminate\Support\Facades\Cache;

/**
 * Polls cricketliveapi.com and stores what the board, the panels and the market
 * cycle need.
 *
 * Two feeds:
 *   live      /cricket/matches/live        every CRICKETLIVEAPI_POLL_SECONDS
 *   upcoming  /cricket/schedule/{scope}    every CRICKETLIVEAPI_SCHEDULE_SECONDS
 *
 * Quota discipline: one live-list call per poll, a scorecard call for at most
 * CRICKETLIVEAPI_DETAIL_LIMIT live matches, and one cheap schedule call every
 * 15 minutes. The client itself refuses to spend more than
 * CRICKETLIVEAPI_DAILY_BUDGET calls per day.
 *
 * Every stored match is handed to CricketLiveApiSportsbook, which creates the
 * MatchGame + match-winner market the client, agent and admin panels read.
 *
 * Settlement safety: the live endpoint only lists matches that are still live,
 * so a finished match simply disappears. Absence is recorded as stale, never as
 * completed — completion has to come from an explicit status so markets are not
 * settled by inference from a missing row.
 */
final class CricketLiveApiSync
{
    public function __construct(
        private CricketLiveApiClient $client,
        private CricketLiveApiParser $parser,
        private CricketLiveApiSportsbook $sportsbook,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(bool $force = false): array
    {
        if (! setting_enabled('cricket_live_api_enabled', false)) {
            return ['skipped' => 'disabled'];
        }

        if (! $this->client->isConfigured()) {
            return ['skipped' => 'missing_credentials'];
        }

        $poll = max(30, (int) config('services.cricketliveapi.poll_seconds', 120));
        $last = (int) Cache::get('cricketliveapi:last_poll', 0);

        if (! $force && $last > 0 && (time() - $last) < $poll) {
            // Still worth a cheap attempt at the fixtures list.
            $upcoming = $this->syncUpcoming($force);

            return [
                'skipped' => 'throttled',
                'retry_in' => $poll - (time() - $last),
                'upcoming' => $upcoming,
            ];
        }

        $live = $this->client->liveMatches();

        if (! ($live['success'] ?? false)) {
            // Do not move last_poll on a failure: the next schedule tick retries.
            return [
                'ok' => false,
                'error' => $live['error'] ?? 'Live list unavailable.',
                'error_code' => $live['error_code'] ?? null,
            ];
        }

        Cache::put('cricketliveapi:last_poll', time(), 3600);

        $matches = $this->parser->matches($live['data']);
        $detailLimit = max(0, (int) config('services.cricketliveapi.detail_limit', 2));
        $withCommentary = (bool) config('services.cricketliveapi.commentary', false);
        $details = 0;
        $saved = 0;
        $seen = [];

        foreach ($matches as $row) {
            $match = CricketLiveApiMatch::firstOrNew(['match_id' => $row['match_id']]);
            $isLive = $row['status_group'] === CricketStatus::LIVE;
            // The live feed already carries verified innings, so a scorecard call
            // is only needed when that block is missing.
            $innings = is_array($row['innings'] ?? null) ? $row['innings'] : [];
            $commentary = null;

            if ($innings === [] && $isLive && ($detailLimit === 0 || $details < $detailLimit)) {
                $details++;
                $detail = $this->client->scorecard($row['match_id']);

                if (($detail['success'] ?? false)) {
                    $innings = $this->parser->innings($detail['data']);
                }

                if ($withCommentary) {
                    $text = $this->client->commentary($row['match_id']);

                    if (($text['success'] ?? false)) {
                        $commentary = $this->parser->commentary($text['data']);
                    }
                }
            }

            // Keep the last verified innings when a detail call fails, and let
            // the stale flag tell the board the numbers are old.
            if ($innings === [] && is_array($match->innings) && $match->innings !== []) {
                $innings = $match->innings;
            }

            $match->fill([
                'label' => $row['label'],
                'team1' => $row['team1'] !== '' ? $row['team1'] : null,
                'team2' => $row['team2'] !== '' ? $row['team2'] : null,
                'format' => $row['format'],
                'venue' => $row['venue'],
                'series' => $row['series'],
                'status' => $row['status_raw'],
                'status_group' => $row['status_group'],
                'status_label' => $row['status_label'],
                'play_state' => $row['play_state'],
                'score_text' => $row['score_text'],
                'innings' => $innings,
                'commentary' => $commentary ?? $match->commentary,
                'market_ready' => $this->ready($innings),
                'completed' => $row['status_group'] === CricketStatus::COMPLETED,
                'stale' => false,
                'absent_polls' => 0,
                'fetched_at' => now(),
            ]);

            // The live payload has no kick-off time; never overwrite a real one.
            if ($row['start_time'] !== null) {
                $match->start_time = $row['start_time'];
            }

            $match->save();
            $this->sportsbook->ensureOne($match);

            $saved++;
            $seen[$row['match_id']] = true;
        }

        $absent = $this->markAbsent($seen);
        $upcoming = $this->syncUpcoming($force);

        return [
            'ok' => true,
            'listed' => count($matches),
            'saved' => $saved,
            'detail_calls' => $details,
            'absent' => $absent,
            'calls_today' => $this->client->health()['calls_today'],
            'upcoming' => $upcoming,
        ];
    }

    /**
     * Upcoming fixtures, throttled separately from the live poll.
     *
     * @return array<string, mixed>
     */
    private function syncUpcoming(bool $force = false): array
    {
        $seconds = max(60, (int) config('services.cricketliveapi.schedule_seconds', 900));
        $last = (int) Cache::get('cricketliveapi:last_schedule', 0);

        if (! $force && $last > 0 && (time() - $last) < $seconds) {
            return ['skipped' => 'throttled'];
        }

        $result = $this->client->upcoming();

        if (! ($result['success'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'Schedule unavailable.'];
        }

        Cache::put('cricketliveapi:last_schedule', time(), 86400);

        $saved = 0;
        $skippedLive = 0;

        foreach ($this->parser->fixtures($result['data']) as $row) {
            $match = CricketLiveApiMatch::firstOrNew(['match_id' => $row['match_id']]);

            // A fixture that has genuinely gone live must not be pushed back to
            // upcoming by the slower schedule feed. The exception is a row the
            // provider now calls "Upcoming Match" (e.g. after a status fix), and
            // that has not started yet: correcting it is the whole point.
            $providerSaysUpcoming = $row['status_group'] === CricketStatus::UPCOMING;
            $started = $match->start_time !== null && $match->start_time->isPast();

            if ($match->exists && ! $match->completed && $match->status_group === CricketStatus::LIVE
                && ! ($providerSaysUpcoming && ! $started)) {
                $skippedLive++;

                if (! $match->start_time && $row['start_time'] !== null) {
                    $match->start_time = $row['start_time'];
                    $match->save();
                }

                $this->sportsbook->ensureOne($match);

                continue;
            }

            $match->fill([
                'label' => $row['label'],
                'team1' => $row['team1'] !== '' ? $row['team1'] : null,
                'team2' => $row['team2'] !== '' ? $row['team2'] : null,
                'format' => $row['format'],
                'venue' => $row['venue'],
                'series' => $row['series'],
                'start_time' => $row['start_time'],
                'status' => $row['status_raw'],
                'status_group' => $row['status_group'],
                'status_label' => $row['status_label'],
                'play_state' => $row['play_state'],
                'score_text' => null,
                'completed' => false,
                'stale' => false,
                'absent_polls' => 0,
                'fetched_at' => now(),
            ]);

            // A fixture has no innings; keep any already stored ones.
            if (! is_array($match->innings)) {
                $match->innings = [];
            }

            $match->market_ready = $this->ready($match->innings);
            $match->save();
            $this->sportsbook->ensureOne($match);
            $saved++;
        }

        return ['ok' => true, 'saved' => $saved, 'skipped_live' => $skippedLive];
    }

    /**
     * Live rows that vanished from the feed: flag stale, never complete them.
     *
     * @param  array<int, bool>  $seen
     */
    private function markAbsent(array $seen): int
    {
        $stale = CricketLiveApiMatch::query()
            ->where('completed', false)
            ->where('status_group', CricketStatus::LIVE)
            ->when($seen !== [], fn ($query) => $query->whereNotIn('match_id', array_keys($seen)))
            ->limit(20)
            ->get();

        foreach ($stale as $match) {
            $match->forceFill([
                'stale' => true,
                'absent_polls' => min(255, (int) $match->absent_polls + 1),
            ])->save();
        }

        return $stale->count();
    }

    /**
     * A total is only trusted when runs, wickets and a parseable overs value all
     * exist for every innings; otherwise the market cycle must stay suspended.
     *
     * @param  array<int, mixed>  $innings
     */
    private function ready(array $innings): bool
    {
        if ($innings === []) {
            return false;
        }

        foreach ($innings as $inning) {
            if (! is_array($inning)) {
                return false;
            }

            if (! isset($inning['runs'], $inning['wickets'], $inning['overs'])) {
                return false;
            }

            if (! is_numeric($inning['runs']) || ! is_numeric($inning['wickets'])) {
                return false;
            }

            if (OverClock::parse($inning['overs']) === null) {
                return false;
            }
        }

        return true;
    }
}
