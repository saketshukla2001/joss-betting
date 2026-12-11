<?php

namespace App\Services\Cricket;

use App\Support\CricketStatus;
use App\Support\PlayState;

/**
 * Normalises cricketliveapi.com payloads into the shapes the board and the
 * market cycle already consume.
 *
 * Documented shapes:
 *   live     {"data":{"matches":[{"match_id","teams","format","status","score","venue"}]}}
 *   card     {"data":{"innings":[{"team","total","overs","batting","bowling","fall_of_wickets"}]}}
 *   comm.    {"data":{"commentary":[{"over","event","text"}]}}
 *   squads   {"data":{"teams":[{"team","playing_xi","bench"}]}}
 *   fantasy  {"data":{"players":[{"player_id","name","points","breakdown"}]}}
 *
 * The provider ships display strings ("187/3 (18.4 ov)") rather than numbers, so
 * every number the markets read is parsed here and left null when it cannot be
 * verified. A null total makes the match unready instead of betting on a guess.
 */
final class CricketLiveApiParser
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function matches(mixed $data): array
    {
        $rows = $this->list($data, 'matches');
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['match_id']) || ! is_numeric($row['match_id'])) {
                continue;
            }

            $out[] = $this->match($row);
        }

        return $out;
    }

    /**
     * One match row. The live and upcoming feeds use first_team/second_team with
     * structured innings; the documented sample used a single "teams" string and
     * a display score, so both are accepted.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function match(array $row): array
    {
        $first = is_array($row['first_team'] ?? null) ? $row['first_team'] : null;
        $second = is_array($row['second_team'] ?? null) ? $row['second_team'] : null;

        if ($first !== null || $second !== null) {
            $team1 = $this->text($first['full_name'] ?? null) ?? $this->text($first['name'] ?? null) ?? '';
            $team2 = $this->text($second['full_name'] ?? null) ?? $this->text($second['name'] ?? null) ?? '';
            $teams = trim($team1.' vs '.$team2);
            $innings = $this->teamInnings($first, $team1);
            $innings = array_merge($innings, $this->teamInnings($second, $team2));
            $current = $innings !== [] ? $innings[array_key_last($innings)] : null;

            // Pick one classifier-friendly string. "In Progress" is too generic to
            // classify (it hides stumps/breaks), while "Preview" already says the
            // match has not started, so the other field is the better signal.
            $raw = $this->text($row['status'] ?? null) ?? '';
            $detail = $this->text($row['status_detail'] ?? null) ?? '';
            $primary = $raw === '' || strcasecmp($raw, 'In Progress') === 0
                ? ($detail !== '' ? $detail : $raw)
                : $raw;
            $status = $this->status($primary);

            return [
                'match_id' => (int) $row['match_id'],
                'label' => $this->text($row['title'] ?? null) ?? $teams,
                'team1' => $team1,
                'team2' => $team2,
                'format' => $this->text($row['format'] ?? null),
                'venue' => $this->text($row['venue'] ?? null),
                'series' => $this->text($row['series_name'] ?? null),
                'status_raw' => $status['raw'],
                'status_group' => $status['group'],
                'status_label' => $status['label'],
                'play_state' => $status['play'],
                'score_text' => is_array($current) ? trim(($current['runs'] ?? '').'/'.($current['wickets'] ?? '').' ('.($current['overs'] ?? '').' ov)') : null,
                'runs' => $current['runs'] ?? null,
                'wickets' => $current['wickets'] ?? null,
                'overs' => $current['overs'] ?? null,
                'innings' => $innings,
                'start_time' => $this->startTime($row['date'] ?? $row['start_time'] ?? null),
            ];
        }

        // Documented sample shape: {"teams":"A vs B","score":"187/3 (18.4 ov)"}.
        $teams = trim((string) ($row['teams'] ?? ''));
        [$team1, $team2] = $this->teams($teams);
        $status = $this->status(isset($row['status']) ? (string) $row['status'] : null);
        $score = $this->parseScore($row['score'] ?? null);

        return [
            'match_id' => (int) $row['match_id'],
            'label' => $teams !== '' ? $teams : trim($team1.' vs '.$team2),
            'team1' => $team1,
            'team2' => $team2,
            'format' => $this->text($row['format'] ?? null),
            'venue' => $this->text($row['venue'] ?? null),
            'series' => $this->text($row['series'] ?? null),
            'status_raw' => $status['raw'],
            'status_group' => $status['group'],
            'status_label' => $status['label'],
            'play_state' => $status['play'],
            'score_text' => $this->text($row['score'] ?? null),
            'runs' => $score['runs'],
            'wickets' => $score['wickets'],
            'overs' => $score['overs'],
            'innings' => [],
            'start_time' => $this->startTime($row['start_time'] ?? null),
        ];
    }

    /**
     * Board innings from a team block: {"full_name":"A","innings":[{"runs","wickets","overs"}]}.
     *
     * @param  array<string, mixed>|null  $team
     * @return array<int, array<string, mixed>>
     */
    private function teamInnings(?array $team, string $name): array
    {
        $rows = is_array($team['innings'] ?? null) ? $team['innings'] : [];
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $overs = $this->overs($row['overs'] ?? null);

            if (! is_numeric($row['runs'] ?? null) || ! is_numeric($row['wickets'] ?? null) || $overs === null) {
                continue;
            }

            $out[] = [
                'team' => $name !== '' ? $name : null,
                'runs' => (int) $row['runs'],
                'wickets' => (int) $row['wickets'],
                'overs' => $overs,
                'declared' => (bool) ($row['is_declared'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Upcoming fixtures: {"fixtures":[{"match_id","teams","format","venue","start_time"}]}.
     * A fixture carries no status field, so it is always an upcoming match.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fixtures(mixed $data): array
    {
        return $this->matches($data);
    }

    /**
     * Accepts an ISO timestamp ("2026-06-18T10:30:00Z") or a date string.
     */
    private function startTime(mixed $value): ?\Illuminate\Support\Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            // The provider sends GMT. Store it in the app timezone, otherwise a
            // naive "start_time >= now() - 6h" filter is off by the UTC offset.
            return \Illuminate\Support\Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Board innings: every entry must carry numeric runs, wickets and an overs
     * value OverClock understands, otherwise the market state cannot be built.
     *
     * @return array<int, array<string, mixed>>
     */
    public function innings(mixed $data): array
    {
        $rows = $this->list($data, 'innings');
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $total = $this->parseScore($row['score'] ?? $row['total'] ?? null);
            $overs = $this->overs($row['overs'] ?? null) ?? $total['overs'] ?? $this->ballOvers($row['balls'] ?? null);

            // A total written as "187/3" already carries the overs when the
            // provider inlines them, otherwise the separate overs field wins.
            $out[] = [
                'team' => $this->text($row['bat_team'] ?? $row['team'] ?? null),
                'runs' => $total['runs'],
                'wickets' => $total['wickets'],
                'overs' => $overs,
                'total_text' => $this->text($row['score'] ?? $row['total'] ?? null),
                'batting' => $this->batting($row['batsmen'] ?? $row['batting'] ?? null),
                'bowling' => $this->bowling($row['bowlers'] ?? $row['bowling'] ?? null),
                'fall_of_wickets' => $this->stringList($row['fall_of_wickets'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array{over: string|null, event: string|null, text: string}>
     */
    public function commentary(mixed $data): array
    {
        $rows = $this->list($data, 'commentary');
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $text = trim(strip_tags((string) ($row['text'] ?? $row['commentary'] ?? '')));

            if ($text === '') {
                continue;
            }

            $out[] = [
                'over' => $this->overs($row['over'] ?? null),
                'event' => $this->text($row['event'] ?? $row['ball_metric'] ?? null),
                'text' => $text,
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array{team: string|null, playing_xi: array<int, array<string, mixed>>, bench: array<int, array<string, mixed>>}>
     */
    public function squads(mixed $data): array
    {
        $rows = $this->list($data, 'teams');
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $out[] = [
                'team' => $this->text($row['team'] ?? $row['team_name'] ?? $row['name'] ?? null),
                'playing_xi' => $this->players($row['playing_xi'] ?? $row['playingxi'] ?? null),
                'bench' => $this->players($row['bench'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array{player_id: int|null, name: string, points: float|null, breakdown: array<string, mixed>}>
     */
    public function fantasyPoints(mixed $data): array
    {
        $rows = $this->list($data, 'players');
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['player'] ?? $row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $points = $row['fantasy_points'] ?? $row['points'] ?? null;
            $breakdown = is_array($row['breakdown'] ?? null) ? $row['breakdown'] : [];

            $out[] = [
                'player_id' => isset($row['player_id']) && is_numeric($row['player_id']) ? (int) $row['player_id'] : null,
                'name' => $name,
                'points' => is_numeric($points) ? (float) $points : null,
                'breakdown' => $breakdown,
            ];
        }

        return $out;
    }

    /**
     * "187/3 (18.4 ov)", "187/3", "187" and "45/0 (5 ov)" all resolve here.
     *
     * @return array{runs: int|null, wickets: int|null, overs: string|null}
     */
    public function parseScore(mixed $score): array
    {
        if ($score === null || is_array($score)) {
            return ['runs' => null, 'wickets' => null, 'overs' => null];
        }

        $text = trim((string) $score);

        if ($text === '') {
            return ['runs' => null, 'wickets' => null, 'overs' => null];
        }

        $overs = null;

        if (preg_match('/(\d+(?:\.\d)?)\s*(?:ov\b|overs?\b)/i', $text, $m) === 1) {
            $overs = $this->overs($m[1]);
        } elseif (preg_match('/\(([\d.]+)\s*\/?\s*\d*\s*ov?\)/i', $text, $m) === 1) {
            $overs = $this->overs($m[1]);
        }

        if (preg_match('/(\d+)\s*\/\s*(\d+)/', $text, $m) === 1) {
            return ['runs' => (int) $m[1], 'wickets' => (int) $m[2], 'overs' => $overs];
        }

        if (preg_match('/^\s*(\d+)\s*$/', $text, $m) === 1) {
            return ['runs' => (int) $m[1], 'wickets' => null, 'overs' => $overs];
        }

        return ['runs' => null, 'wickets' => null, 'overs' => $overs];
    }

    /**
     * @return array{raw: string, group: string, label: string, play: string}
     */
    public function status(?string $raw): array
    {
        $raw = trim((string) $raw);
        $play = PlayState::classify($raw);
        $normalized = CricketStatus::normalize($raw);

        // The feed literally says "Upcoming Match", which neither helper knows.
        if (str_contains(strtolower($raw), 'upcoming')) {
            return [
                'raw' => $raw,
                'group' => CricketStatus::UPCOMING,
                'label' => 'Upcoming',
                'play' => PlayState::UPCOMING,
            ];
        }

        // Abandoned/cancelled reads as a result, so CricketStatus wins there.
        $group = match (true) {
            $normalized['group'] === CricketStatus::COMPLETED => CricketStatus::COMPLETED,
            $play === PlayState::UPCOMING => CricketStatus::UPCOMING,
            in_array($play, [PlayState::IN_PLAY, PlayState::BREAK, PlayState::STUMPS, PlayState::INTERRUPTED], true) => CricketStatus::LIVE,
            $normalized['group'] !== CricketStatus::OTHER => $normalized['group'],
            // "live" is the provider's default state, so an unknown label on a
            // row that is still listed as live must not silently become a result.
            default => CricketStatus::LIVE,
        };

        return [
            'raw' => $raw,
            'group' => $group,
            'label' => $normalized['label'],
            'play' => $play,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function teams(string $teams): array
    {
        $parts = preg_split('/\s+(?:vs\.?|v)\s+/i', $teams, 2) ?: [];
        $home = trim((string) ($parts[0] ?? ''));
        $away = trim((string) ($parts[1] ?? ''));

        return [$home, $away];
    }

    /**
     * Overs arrive as "18.4", "18.4 ov" or a bare number. Anything else is
     * rejected so OverClock never parses a made-up clock.
     */
    /**
     * Some payloads publish balls rather than overs.
     */
    private function ballOvers(mixed $balls): ?string
    {
        if (! is_numeric($balls)) {
            return null;
        }

        $total = (int) $balls;

        return intdiv($total, 6).'.'.($total % 6);
    }

    private function overs(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        if (preg_match('/(\d+(?:\.\d)?)\s*$/', $text, $m) !== 1) {
            return null;
        }

        $number = $m[1];

        if (preg_match('/^(\d+)(?:\.(\d))?$/', $number, $parts) !== 1) {
            return null;
        }

        $balls = isset($parts[2]) ? (int) $parts[2] : 0;

        // OverClock treats ".6" as the next over; a ".7" is not a real ball.
        if ($balls > 6) {
            return null;
        }

        return $number;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function batting(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? $row['batsman'] ?? $row['player'] ?? ''));

            if ($name === '') {
                continue;
            }

            $out[] = [
                'name' => $name,
                'runs' => $this->int($row['runs'] ?? null),
                'balls' => $this->int($row['balls'] ?? null),
                'fours' => $this->int($row['fours'] ?? null),
                'sixes' => $this->int($row['sixes'] ?? null),
                'sr' => is_numeric($row['strike_rate'] ?? $row['sr'] ?? null) ? (float) ($row['strike_rate'] ?? $row['sr']) : null,
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bowling(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? $row['bowler'] ?? $row['player'] ?? ''));

            if ($name === '') {
                continue;
            }

            $out[] = [
                'name' => $name,
                'overs' => $this->overs($row['overs'] ?? null),
                'maidens' => $this->int($row['maidens'] ?? null),
                'runs' => $this->int($row['runs'] ?? null),
                'wickets' => $this->int($row['wickets'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function players(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? $row['player'] ?? ''));

            if ($name === '') {
                continue;
            }

            $out[] = [
                'player_id' => isset($row['player_id']) && is_numeric($row['player_id']) ? (int) $row['player_id'] : null,
                'name' => $name,
                'role' => $this->text($row['role'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * Pulls a list out of either {"data":{"matches":[...]}} or a bare list.
     *
     * @return array<int, mixed>
     */
    private function list(mixed $data, string $key): array
    {
        if (! is_array($data)) {
            return [];
        }

        $rows = $data[$key] ?? null;

        if (is_array($rows)) {
            return array_values($rows);
        }

        return array_is_list($data) ? array_values($data) : [];
    }

    /**
     * @return array<int, string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($row) => is_scalar($row) ? trim((string) $row) : null,
            $value
        ), fn ($row) => is_string($row) && $row !== ''));
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}
