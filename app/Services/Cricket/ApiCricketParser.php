<?php

namespace App\Services\Cricket;

use App\Services\Cricket\Markets\OverClock;
use App\Support\PlayState;

/**
 * Reads only the fields published in the API-Cricket v2 livescore and events
 * examples. Missing or unexpected values stay null instead of being guessed.
 */
final class ApiCricketParser
{
    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    public function event(array $event): ?array
    {
        $eventKey = $this->key($event['event_key'] ?? null);

        if ($eventKey === null) {
            return null;
        }

        $home = $this->text($event, 'event_home_team', 120);
        $away = $this->text($event, 'event_away_team', 120);
        $status = $this->text($event, 'event_status', 80);
        $statusInfo = $this->text($event, 'event_status_info', 255);
        $play = $this->playState($status, $statusInfo);
        $extras = $this->extraInnings($event['extra'] ?? null, $home, $away);
        $wickets = $this->wickets($eventKey, $event['wickets'] ?? null);
        $this->applyWickets($extras, $wickets, $event, $home, $away);
        $market = $this->marketInnings($extras);
        $comments = $this->comments($event['comments'] ?? null);
        $latest = $this->latestComment($comments, $market);
        $ahead = $this->commentaryAhead($latest, $market);
        $batting = $market !== [] ? ($market[array_key_last($market)]['team'] ?? null) : null;
        $currentLabel = $market !== [] ? ($market[array_key_last($market)]['label'] ?? null) : ($latest['innings'] ?? null);

        if (! is_string($batting) || $batting === '') {
            $batting = $this->serviceTeam($event, $home, $away);
        }

        return [
            'event_key' => $eventKey,
            'home_team' => $home,
            'away_team' => $away,
            'home_team_key' => $this->key($event['home_team_key'] ?? null),
            'away_team_key' => $this->key($event['away_team_key'] ?? null),
            'league_name' => $this->text($event, 'league_name', 160),
            'league_key' => $this->key($event['league_key'] ?? null),
            'event_type' => $this->text($event, 'event_type', 40),
            'event_status' => $status,
            'event_status_info' => $statusInfo,
            'event_live' => $this->flag($event['event_live'] ?? null),
            'event_date_start' => $this->date($event['event_date_start'] ?? null),
            'event_time' => $this->text($event, 'event_time', 16),
            'toss' => $this->text($event, 'event_toss', 255),
            'stadium' => $this->text($event, 'event_stadium', 255),
            'home_service' => $this->text($event, 'event_service_home', 40),
            'away_service' => $this->text($event, 'event_service_away', 40),
            'home_final' => $this->text($event, 'event_home_final_result', 80),
            'away_final' => $this->text($event, 'event_away_final_result', 80),
            'home_rr' => $this->text($event, 'event_home_rr', 20),
            'away_rr' => $this->text($event, 'event_away_rr', 20),
            'play_state' => $play,
            'completed' => $play === PlayState::COMPLETED,
            'batting_team' => $batting,
            'bowling_team' => $this->bowlingTeam($batting, $home, $away),
            'current_innings' => is_string($currentLabel) ? mb_substr($currentLabel, 0, 120) : null,
            'extras_text' => $this->currentExtrasText($extras, $market),
            'innings' => array_map(fn (array $inning) => $this->publicInning($inning), $extras),
            'market_innings' => $market,
            'market_ready' => $market !== [],
            'commentary_ahead' => $ahead,
            'recent_posts' => array_slice($this->recentPosts($comments), 0, 8),
            'latest_wicket' => $this->latestWicket($wickets, $market),
            'players' => $this->players($event['scorecard'] ?? null),
            'deliveries' => $this->deliveries($eventKey, $comments),
            'wickets' => $wickets,
        ];
    }

    /**
     * @param  mixed  $result
     * @return array<int, array<string, mixed>>
     */
    public function events(mixed $result): array
    {
        if (! is_array($result)) {
            return [];
        }

        if (array_key_exists('event_key', $result)) {
            $parsed = $this->event($result);

            return $parsed === null ? [] : [$parsed];
        }

        $events = [];

        foreach ($result as $row) {
            if (! is_array($row)) {
                continue;
            }

            $parsed = $this->event($row);

            if ($parsed !== null) {
                $events[] = $parsed;
            }
        }

        return $events;
    }

    public static function fingerprint(string $eventKey, string ...$parts): string
    {
        return hash('sha256', $eventKey."\n".implode("\n", $parts));
    }

    /**
     * @param  array<int, array<string, mixed>>  $comments
     * @param  array<int, array<string, mixed>>  $market
     * @return array<string, mixed>|null
     */
    private function latestComment(array $comments, array $market): ?array
    {
        $current = $market !== [] ? (string) ($market[array_key_last($market)]['label'] ?? '') : '';
        $preferred = null;

        foreach ($comments as $comment) {
            $label = (string) ($comment['innings'] ?? '');

            if (strcasecmp($label, 'Live') === 0) {
                return $comment;
            }

            if ($preferred === null && $current !== '' && strcasecmp($label, $current) === 0) {
                $preferred = $comment;
            }
        }

        return $preferred ?? ($comments[0] ?? null);
    }

    /**
     * @param  array<string, mixed>|null  $latest
     * @param  array<int, array<string, mixed>>  $market
     */
    private function commentaryAhead(?array $latest, array $market): bool
    {
        if ($latest === null || $market === []) {
            return false;
        }

        $comment = $this->clockValue($latest['overs'] ?? null);
        $score = $this->clockValue($market[array_key_last($market)]['overs'] ?? null);

        return $comment !== null && $score !== null && $comment > $score;
    }

    private function clockValue(mixed $overs): ?int
    {
        $clock = OverClock::parse(is_scalar($overs) ? (string) $overs : null);

        if ($clock === null) {
            return null;
        }

        return ($clock['completed'] * 6) + $clock['balls'];
    }

    /**
     * @param  mixed  $extra
     * @return array<int, array<string, mixed>>
     */
    private function extraInnings(mixed $extra, ?string $home, ?string $away): array
    {
        if (! is_array($extra)) {
            return [];
        }

        $innings = [];

        foreach ($extra as $label => $block) {
            if (! is_array($block)) {
                continue;
            }

            $name = $this->scalar($block['innings'] ?? null, 120) ?? (is_string($label) ? mb_substr($label, 0, 120) : null);

            if ($name === null || strcasecmp($name, 'Live') === 0) {
                continue;
            }

            $total = $this->total($this->scalar($block['total'] ?? null, 80));

            if ($total === null) {
                continue;
            }

            $team = $this->teamFromLabel($name, $home, $away);

            $innings[] = [
                'label' => $name,
                'team' => $team,
                'runs' => $total['runs'],
                'wickets' => null,
                'overs' => $total['overs'],
                'extras_text' => $this->scalar($block['text'] ?? null, 120),
            ];
        }

        return $innings;
    }

    /**
     * @param  array<int, array<string, mixed>>  $innings
     * @param  array<int, array<string, mixed>>  $wickets
     * @param  array<string, mixed>  $event
     */
    private function applyWickets(array &$innings, array $wickets, array $event, ?string $home, ?string $away): void
    {
        $homeScore = $this->serviceScore($this->scalar($event['event_service_home'] ?? null, 40));
        $awayScore = $this->serviceScore($this->scalar($event['event_service_away'] ?? null, 40));

        foreach ($innings as &$inning) {
            $fromFall = $this->wicketsAtRuns($wickets, (string) $inning['label'], (int) $inning['runs']);
            $fromService = null;

            if ($homeScore !== null && $inning['team'] === $home && $homeScore['runs'] === $inning['runs'] && $awayScore === null) {
                $fromService = $homeScore['wickets'];
            } elseif ($awayScore !== null && $inning['team'] === $away && $awayScore['runs'] === $inning['runs'] && $homeScore === null) {
                $fromService = $awayScore['wickets'];
            } elseif ($homeScore !== null && $inning['team'] === $home && $homeScore['runs'] === $inning['runs'] && ($awayScore === null || $inning['team'] !== $away)) {
                $fromService = $homeScore['wickets'];
            }

            if ($fromFall !== null && $fromService !== null && $fromFall !== $fromService) {
                $inning['wickets'] = null;
            } else {
                $inning['wickets'] = $fromService ?? $fromFall;
            }
        }

        unset($inning);
    }

    /**
     * Every innings in the chain needs a verified wicket count. A gap would
     * make the current innings number look smaller than it is.
     *
     * @param  array<int, array<string, mixed>>  $innings
     * @return array<int, array<string, mixed>>
     */
    private function marketInnings(array $innings): array
    {
        $market = [];

        foreach ($innings as $inning) {
            if ($inning['wickets'] === null || $inning['team'] === null || $inning['overs'] === null) {
                return [];
            }

            $market[] = [
                'team' => $inning['team'],
                'runs' => $inning['runs'],
                'wickets' => $inning['wickets'],
                'overs' => $inning['overs'],
                'label' => $inning['label'],
            ];
        }

        return $market;
    }

    /**
     * @param  array<int, array<string, mixed>>  $wickets
     */
    private function wicketsAtRuns(array $wickets, string $label, int $runs): ?int
    {
        $found = null;

        foreach ($wickets as $wicket) {
            if (strcasecmp((string) ($wicket['innings'] ?? ''), $label) !== 0) {
                continue;
            }

            $score = $this->serviceScore($wicket['score'] ?? null);

            if ($score === null || $score['runs'] !== $runs) {
                continue;
            }

            if ($found !== null && $found !== $score['wickets']) {
                return null;
            }

            $found = $score['wickets'];
        }

        return $found;
    }

    /**
     * @param  mixed  $comments
     * @return array<int, array<string, mixed>>
     */
    private function comments(mixed $comments): array
    {
        if (! is_array($comments)) {
            return [];
        }

        $rows = [];

        foreach ($comments as $label => $list) {
            if (! is_array($list)) {
                continue;
            }

            if ($this->isComment($list)) {
                $list = [$list];
            }

            $name = is_string($label) ? $label : null;

            foreach ($list as $comment) {
                if (! is_array($comment)) {
                    continue;
                }

                $innings = $this->scalar($comment['innings'] ?? null, 120) ?? ($name !== null ? mb_substr($name, 0, 120) : null);

                if ($innings === null) {
                    continue;
                }

                $rows[] = [
                    'innings' => $innings,
                    'balls' => $this->scalar($comment['balls'] ?? null, 8),
                    'overs' => $this->scalar($comment['overs'] ?? null, 20),
                    'ended' => $this->scalar($comment['ended'] ?? null, 16),
                    'runs_raw' => $this->scalar($comment['runs'] ?? null, 16),
                    'post' => $this->scalar($comment['post'] ?? null, 2000),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $comment
     */
    private function isComment(array $comment): bool
    {
        return array_key_exists('post', $comment) || array_key_exists('overs', $comment) || array_key_exists('runs', $comment);
    }

    /**
     * @param  array<int, array<string, mixed>>  $comments
     * @return array<int, array<string, mixed>>
     */
    private function deliveries(string $eventKey, array $comments): array
    {
        $deliveries = [];

        foreach ($comments as $comment) {
            $runs = $this->runs($comment['runs_raw'] ?? null);
            $overs = $comment['overs'] ?? null;
            $ended = $comment['ended'] ?? null;
            $post = (string) ($comment['post'] ?? '');
            $uncertain = $runs === null
                || $post === ''
                || ! str_contains($post, ' ')
                || ($overs !== null && OverClock::parse($overs) === null)
                || ($ended !== null && strcasecmp($ended, 'No') !== 0);

            $deliveries[] = [
                'event_key' => $eventKey,
                'innings' => $comment['innings'],
                'balls' => $comment['balls'],
                'overs' => $overs,
                'ended' => $ended,
                'runs' => $runs,
                'runs_raw' => $comment['runs_raw'],
                'post' => $comment['post'],
                'uncertain' => $uncertain,
                'fingerprint' => self::fingerprint(
                    $eventKey,
                    (string) $comment['innings'],
                    (string) ($overs ?? ''),
                    (string) ($comment['balls'] ?? ''),
                    (string) ($comment['runs_raw'] ?? ''),
                    (string) ($comment['post'] ?? ''),
                    (string) ($ended ?? '')
                ),
            ];
        }

        return $deliveries;
    }

    /**
     * @param  array<int, array<string, mixed>>  $comments
     * @return array<int, array<string, mixed>>
     */
    private function recentPosts(array $comments): array
    {
        $live = array_values(array_filter(
            $comments,
            fn (array $comment) => strcasecmp((string) $comment['innings'], 'Live') === 0
        ));
        $source = $live !== [] ? $live : $comments;
        $source = array_values(array_filter($source, fn (array $comment) => $this->displayableComment($comment)));

        return array_slice(array_map(fn (array $comment) => [
            'innings' => $comment['innings'],
            'overs' => $comment['overs'],
            'balls' => $comment['balls'],
            'runs' => $comment['runs_raw'],
            'post' => $comment['post'],
        ], $source), 0, 8);
    }

    /**
     * The documented commentary post is a sentence. Tokens such as "F" or "1"
     * are stored, but they are not shown as the current ball.
     *
     * @param  array<string, mixed>  $comment
     */
    private function displayableComment(array $comment): bool
    {
        $post = (string) ($comment['post'] ?? '');

        if ($post === '' || ! str_contains($post, ' ')) {
            return false;
        }

        if ($this->runs($comment['runs_raw'] ?? null) === null) {
            return false;
        }

        return ! isset($comment['overs']) || $comment['overs'] === null || OverClock::parse($comment['overs']) !== null;
    }

    /**
     * @param  mixed  $groups
     * @return array<int, array<string, mixed>>
     */
    private function wickets(string $eventKey, mixed $groups): array
    {
        if (! is_array($groups)) {
            return [];
        }

        $rows = [];

        foreach ($groups as $label => $list) {
            if (! is_array($list)) {
                continue;
            }

            if (array_key_exists('score', $list) || array_key_exists('fall', $list) || array_key_exists('batsman', $list)) {
                $list = [$list];
            }

            $name = is_string($label) ? $label : null;

            foreach ($list as $wicket) {
                if (! is_array($wicket)) {
                    continue;
                }

                $innings = $this->scalar($wicket['innings'] ?? null, 120) ?? ($name !== null ? mb_substr($name, 0, 120) : null);

                if ($innings === null) {
                    continue;
                }

                $bowler = $this->scalar($wicket['balwer'] ?? null, 120);
                $batsman = $this->scalar($wicket['batsman'] ?? null, 255);
                $fall = $this->scalar($wicket['fall'] ?? null, 40);
                $score = $this->scalar($wicket['score'] ?? null, 40);

                $rows[] = [
                    'event_key' => $eventKey,
                    'innings' => $innings,
                    'fall' => $fall,
                    'bowler' => $bowler,
                    'batsman' => $batsman,
                    'score' => $score,
                    'fingerprint' => self::fingerprint(
                        $eventKey,
                        $innings,
                        (string) ($fall ?? ''),
                        (string) ($bowler ?? ''),
                        (string) ($batsman ?? ''),
                        (string) ($score ?? '')
                    ),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $wickets
     * @param  array<int, array<string, mixed>>  $market
     * @return array<string, mixed>|null
     */
    private function latestWicket(array $wickets, array $market): ?array
    {
        $label = $market !== [] ? (string) ($market[array_key_last($market)]['label'] ?? '') : '';
        $runs = $market !== [] ? (int) ($market[array_key_last($market)]['runs'] ?? -1) : -1;
        $chosen = null;
        $chosenWickets = -1;

        foreach ($wickets as $wicket) {
            if ($label !== '' && strcasecmp((string) $wicket['innings'], $label) !== 0) {
                continue;
            }

            $score = $this->serviceScore($wicket['score'] ?? null);

            if ($score === null || ($runs >= 0 && $score['runs'] > $runs)) {
                continue;
            }

            if ($score['wickets'] >= $chosenWickets) {
                $chosenWickets = $score['wickets'];
                $chosen = [
                    'innings' => $wicket['innings'],
                    'fall' => $wicket['fall'],
                    'bowler' => $wicket['bowler'],
                    'batsman' => $wicket['batsman'],
                    'score' => $wicket['score'],
                ];
            }
        }

        return $chosen;
    }

    /**
     * @param  mixed  $scorecard
     * @return array<int, array<string, mixed>>
     */
    private function players(mixed $scorecard): array
    {
        if (! is_array($scorecard)) {
            return [];
        }

        $players = [];

        foreach ($scorecard as $label => $list) {
            if (! is_array($list)) {
                continue;
            }

            $name = is_string($label) ? mb_substr($label, 0, 120) : null;

            foreach ($list as $player) {
                if (! is_array($player)) {
                    continue;
                }

                $person = $this->scalar($player['player'] ?? null, 120);

                if ($person === null) {
                    continue;
                }

                $players[] = [
                    'innings' => $this->scalar($player['innings'] ?? null, 120) ?? $name,
                    'player' => $person,
                    'type' => $this->scalar($player['type'] ?? null, 40),
                    'status' => $this->scalar($player['status'] ?? null, 120),
                    'runs' => $this->scalar($player['R'] ?? null, 8),
                    'balls' => $this->scalar($player['B'] ?? null, 8),
                ];

                if (count($players) >= 80) {
                    return $players;
                }
            }
        }

        return $players;
    }

    /**
     * @param  array<string, mixed>  $inning
     * @return array<string, mixed>
     */
    private function publicInning(array $inning): array
    {
        return [
            'team' => $inning['team'] ?? $inning['label'],
            'runs' => $inning['runs'],
            'wickets' => $inning['wickets'],
            'overs' => $inning['overs'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $extras
     * @param  array<int, array<string, mixed>>  $market
     */
    private function currentExtrasText(array $extras, array $market): ?string
    {
        $label = $market !== [] ? (string) ($market[array_key_last($market)]['label'] ?? '') : '';

        if ($label !== '') {
            foreach ($extras as $inning) {
                if (strcasecmp((string) $inning['label'], $label) === 0 && ! empty($inning['extras_text'])) {
                    return $inning['extras_text'];
                }
            }
        }

        $last = $extras === [] ? null : $extras[array_key_last($extras)];

        return is_array($last) ? ($last['extras_text'] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function serviceTeam(array $event, ?string $home, ?string $away): ?string
    {
        $homeScore = $this->serviceScore($this->scalar($event['event_service_home'] ?? null, 40));
        $awayScore = $this->serviceScore($this->scalar($event['event_service_away'] ?? null, 40));

        if ($homeScore !== null && $awayScore === null) {
            return $home;
        }

        if ($awayScore !== null && $homeScore === null) {
            return $away;
        }

        return null;
    }

    private function bowlingTeam(?string $batting, ?string $home, ?string $away): ?string
    {
        if ($batting === null || $home === null || $away === null) {
            return null;
        }

        if (strcasecmp($batting, $home) === 0) {
            return $away;
        }

        if (strcasecmp($batting, $away) === 0) {
            return $home;
        }

        return null;
    }

    private function teamFromLabel(string $label, ?string $home, ?string $away): ?string
    {
        $teams = array_values(array_filter([$home, $away], fn (?string $team) => is_string($team) && $team !== ''));
        usort($teams, fn (string $left, string $right) => strlen($right) <=> strlen($left));

        foreach ($teams as $team) {
            $prefix = strtolower($team);

            if (str_starts_with(strtolower($label), $prefix.' ') || strcasecmp($label, $team) === 0) {
                return $team;
            }
        }

        return null;
    }

    private function playState(?string $status, ?string $info): string
    {
        $primary = PlayState::classify($status);

        if ($primary !== PlayState::UNKNOWN) {
            return $primary;
        }

        return PlayState::classify($info);
    }

    /**
     * @return array{runs: int, wickets: int}|null
     */
    private function serviceScore(?string $value): ?array
    {
        if ($value === null || ! preg_match('/^(\d+)\/(\d+)$/', trim($value), $match)) {
            return null;
        }

        $wickets = (int) $match[2];

        if ($wickets > 10) {
            return null;
        }

        return ['runs' => (int) $match[1], 'wickets' => $wickets];
    }

    /**
     * @return array{runs: int, overs: string}|null
     */
    private function total(?string $value): ?array
    {
        if ($value === null || ! preg_match('/^(\d+)\s*\(\s*(\d+(?:\.\d+)?)\s*\)$/', trim($value), $match)) {
            return null;
        }

        if (OverClock::parse($match[2]) === null) {
            return null;
        }

        return ['runs' => (int) $match[1], 'overs' => $match[2]];
    }

    private function runs(?string $value): ?int
    {
        if ($value === null || ! preg_match('/^\d+$/', $value)) {
            return null;
        }

        $runs = (int) $value;

        return $runs <= 255 ? $runs : null;
    }

    private function key(mixed $value): ?string
    {
        $text = $this->scalar($value, 40);

        if ($text === null || ! preg_match('/^[A-Za-z0-9_-]+$/', $text)) {
            return null;
        }

        return $text;
    }

    private function date(mixed $value): ?string
    {
        $text = $this->scalar($value, 10);

        if ($text === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return null;
        }

        return $text;
    }

    private function flag(mixed $value): ?string
    {
        $text = $this->scalar($value, 8);

        return $text;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function text(array $row, string $key, int $max): ?string
    {
        if (! array_key_exists($key, $row)) {
            return null;
        }

        return $this->scalar($row[$key], $max);
    }

    private function scalar(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $max);
    }
}
