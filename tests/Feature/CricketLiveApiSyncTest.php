<?php

namespace Tests\Feature;

use App\Models\CricketLiveApiMatch;
use App\Models\MatchGame;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cricket\CricketLiveApiClient;
use App\Services\Cricket\CricketLiveApiParser;
use App\Services\Cricket\CricketLiveApiSync;
use App\Services\Cricket\Providers\CricketLiveApiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The payloads in these tests are the ones published on the provider's own
 * endpoint pages, so the parser is checked against the documented contract.
 */
class CricketLiveApiSyncTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'paid-cricket-token';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Setting::flushCache();
        // The provider ships disabled; these tests exercise the enabled path.
        Setting::set('cricket_live_api_enabled', '1');
        Config::set('services.cricketliveapi.key', self::KEY);
        Config::set('services.cricketliveapi.base_url', 'https://cricketliveapi.com/api/v1');
        Config::set('services.cricketliveapi.timeout', 15);
        Config::set('services.cricketliveapi.connect_timeout', 5);
        Config::set('services.cricketliveapi.poll_seconds', 120);
        Config::set('services.cricketliveapi.detail_limit', 2);
        Config::set('services.cricketliveapi.daily_budget', 900);
        Config::set('services.cricketliveapi.backoff_seconds', 300);
        Config::set('services.cricketliveapi.commentary', false);
    }

    public function test_parser_parses_published_score_strings(): void
    {
        $parser = app(CricketLiveApiParser::class);

        $this->assertSame(['runs' => 187, 'wickets' => 3, 'overs' => '18.4'], $parser->parseScore('187/3 (18.4 ov)'));
        $this->assertSame(['runs' => 45, 'wickets' => 0, 'overs' => '5'], $parser->parseScore('45/0 (5 ov)'));
        $this->assertSame(['runs' => 187, 'wickets' => 3, 'overs' => null], $parser->parseScore('187/3'));
        $this->assertSame(['runs' => 187, 'wickets' => null, 'overs' => null], $parser->parseScore('187'));
        // A total the parser cannot trust stays null instead of guessing.
        $this->assertSame(['runs' => null, 'wickets' => null, 'overs' => null], $parser->parseScore('India need 45 runs'));
        $this->assertSame(['runs' => null, 'wickets' => null, 'overs' => null], $parser->parseScore(null));
    }

    public function test_parser_reads_the_real_live_payload(): void
    {
        $rows = app(CricketLiveApiParser::class)->matches([
            [
                'match_id' => 178141,
                'title' => 'England Lions tour of South Africa, 2026 - 1st Unofficial Test',
                'format' => 'TEST',
                'venue' => 'LC de Villiers Oval, Pretoria',
                'series_name' => 'England Lions tour of South Africa, 2026',
                'status' => 'In Progress',
                'status_detail' => 'Day 1: Stumps',
                'date' => 'Dec 10, 08:00 GMT',
                'first_team' => [
                    'full_name' => 'England Lions',
                    'innings' => [['runs' => 119, 'wickets' => 3, 'overs' => 28.4, 'is_declared' => false]],
                ],
                'second_team' => ['full_name' => 'South Africa A', 'innings' => []],
            ],
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame(178141, $rows[0]['match_id']);
        $this->assertSame('England Lions', $rows[0]['team1']);
        $this->assertSame('South Africa A', $rows[0]['team2']);
        $this->assertSame('live', $rows[0]['status_group']);
        $this->assertCount(1, $rows[0]['innings']);
        $this->assertSame(119, $rows[0]['innings'][0]['runs']);
        $this->assertSame(3, $rows[0]['innings'][0]['wickets']);
        $this->assertSame('28.4', $rows[0]['innings'][0]['overs']);
        $this->assertSame(119, $rows[0]['runs']);
    }

    public function test_parser_maps_live_status_to_a_live_group(): void
    {
        $parser = app(CricketLiveApiParser::class);

        $this->assertSame('live', $parser->status('live')['group']);
        $this->assertSame('live', $parser->status('Innings break')['group']);
        $this->assertSame('upcoming', $parser->status('scheduled')['group']);
        $this->assertSame('completed', $parser->status('India won by 5 wickets')['group']);
        $this->assertSame('completed', $parser->status('abandoned')['group']);
    }

    public function test_sync_stores_a_verified_score_and_exposes_it_to_the_board(): void
    {
        $this->fake();

        $summary = app(CricketLiveApiSync::class)->run(true);

        $this->assertTrue($summary['ok']);
        $this->assertSame(1, $summary['saved']);
        // The live payload carries innings, so no scorecard call is needed.
        $this->assertSame(0, $summary['detail_calls']);

        $match = CricketLiveApiMatch::firstOrFail();
        $this->assertSame(92411, $match->match_id);
        $this->assertSame('India', $match->team1);
        $this->assertSame('Australia', $match->team2);
        $this->assertSame('live', $match->status_group);
        $this->assertTrue($match->market_ready);
        $this->assertSame('187', (string) $match->innings[0]['runs']);
        $this->assertSame('18.4', $match->innings[0]['overs']);

        Setting::set('cricket_live_api_enabled', '1');

        // One live row plus the upcoming fixture from the schedule feed.
        $rows = app(CricketLiveApiProvider::class)->rows();
        $live = collect($rows)->firstWhere('id', 'cl-92411');
        $this->assertNotNull($live);
        $this->assertSame('cricketliveapi', $live['provider']);
        $this->assertSame('live', $live['kind']);
        $this->assertNull($live['error']);
        $this->assertSame(187, $live['innings'][0]['runs']);
        $this->assertFalse($live['ball_feed']);
    }

    public function test_an_unverified_total_is_never_market_ready(): void
    {
        $this->fake(scorecard: [
            'success' => true,
            'data' => ['innings' => [
                ['bat_team' => 'India', 'score' => '187', 'overs' => '18.4', 'batsmen' => [], 'bowlers' => []],
            ]],
        ], liveHasInnings: false);

        app(CricketLiveApiSync::class)->run(true);

        $match = CricketLiveApiMatch::firstOrFail();
        $this->assertFalse($match->market_ready);
        $this->assertSame([], app(CricketLiveApiProvider::class)->rows()[0]['innings']);
    }

    public function test_absent_match_is_flagged_stale_and_never_completed(): void
    {
        Setting::set('cricket_live_api_enabled', '1');
        $this->fake();

        app(CricketLiveApiSync::class)->run(true);

        // The live feed no longer lists the match: it must not be settled.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn () => Http::response(['success' => true, 'count' => 0, 'data' => []]));
        Cache::forget('cricketliveapi:last_poll');

        $summary = app(CricketLiveApiSync::class)->run(true);

        $this->assertSame(1, $summary['absent']);
        $match = CricketLiveApiMatch::firstOrFail();
        $this->assertTrue($match->stale);
        $this->assertFalse($match->completed);
        $this->assertSame(1, $match->absent_polls);
    }

    public function test_the_daily_budget_refuses_further_calls(): void
    {
        $requested = 0;
        Http::fake(function () use (&$requested) {
            $requested++;

            return Http::response(['status' => 'success', 'data' => ['matches' => []]]);
        });

        // Pretend the plan is already spent for today.
        Cache::put('cricketliveapi:calls:'.now()->format('Ymd'), 900, 172800);

        $summary = app(CricketLiveApiSync::class)->run(true);

        $this->assertFalse($summary['ok']);
        $this->assertSame('quota_exhausted', $summary['error_code']);
        $this->assertSame(0, $requested);

        $this->assertSame(900, app(CricketLiveApiClient::class)->health()['calls_today']);
    }

    public function test_a_429_starts_a_backoff_that_stops_the_next_call(): void
    {
        $requested = 0;
        Http::fake(function () use (&$requested) {
            $requested++;

            return Http::response(['message' => 'Too Many Attempts.'], 429);
        });

        $first = app(CricketLiveApiSync::class)->run(true);

        $this->assertFalse($first['ok']);
        $this->assertSame('rate_limited', $first['error_code']);
        $this->assertSame(1, $requested);

        Cache::forget('cricketliveapi:last_poll');
        $second = app(CricketLiveApiSync::class)->run(true);

        $this->assertSame('rate_limited', $second['error_code']);
        $this->assertSame(1, $requested, 'A backed-off client must not reach the network again.');
    }

    public function test_it_sends_the_bearer_token_and_falls_back_to_the_api_key_header(): void
    {
        $seen = [];

        Http::fake(function (Request $request) use (&$seen) {
            $seen[] = [
                'authorization' => $request->hasHeader('Authorization'),
                'api_key' => $request->hasHeader('X-API-Key'),
            ];

            // The site's marketing copy mentions X-API-Key, so only that succeeds.
            if ($request->hasHeader('X-API-Key')) {
                return Http::response(['status' => 'success', 'data' => ['matches' => []]]);
            }

            return Http::response(['message' => 'Unauthenticated.'], 401);
        });

        $result = app(CricketLiveApiClient::class)->liveMatches();

        $this->assertTrue($result['success']);
        $this->assertSame(['authorization' => true, 'api_key' => false], $seen[0]);
        $this->assertSame(['authorization' => false, 'api_key' => true], $seen[1]);
        $this->assertSame('header', Cache::get('cricketliveapi:auth_scheme'));
    }

    public function test_a_missing_token_does_not_touch_the_network(): void
    {
        Config::set('services.cricketliveapi.key', null);
        Http::fake(fn () => Http::response([], 500));

        $summary = app(CricketLiveApiSync::class)->run(true);

        $this->assertSame('missing_credentials', $summary['skipped']);
        Http::assertNothingSent();
    }

    public function test_the_disabled_flag_keeps_the_provider_out_of_the_board(): void
    {
        Setting::set('cricket_live_api_enabled', '0');
        $this->fake();

        app(CricketLiveApiSync::class)->run(true);

        $this->assertCount(0, app(CricketLiveApiProvider::class)->cards());
    }


    public function test_upcoming_fixtures_become_upcoming_games_with_a_market(): void
    {
        $this->fake();

        $summary = app(CricketLiveApiSync::class)->run(true);

        $this->assertSame(1, $summary['upcoming']['saved']);

        $match = CricketLiveApiMatch::where('match_id', 92500)->firstOrFail();
        $this->assertSame('upcoming', $match->status_group);
        $this->assertNotNull($match->start_time);

        $game = MatchGame::where('provider', 'cricketliveapi')
            ->where('provider_match_id', 'cl-92500')
            ->firstOrFail();

        $this->assertSame('upcoming', $game->status);
        $this->assertSame('England', $game->home_team);
        $this->assertSame('India', $game->away_team);

        $market = $game->markets()->where('name', 'Match winner')->firstOrFail();
        $this->assertSame('open', $market->status);
        $this->assertSame(2, $market->selections()->count());
    }

    public function test_live_match_becomes_a_live_game_that_the_panels_query(): void
    {
        $this->fake();

        app(CricketLiveApiSync::class)->run(true);

        $game = MatchGame::where('provider', 'cricketliveapi')
            ->where('provider_match_id', 'cl-92411')
            ->firstOrFail();

        $this->assertSame('live', $game->status);
        $this->assertSame('India', $game->home_team);
        $this->assertSame('Australia', $game->away_team);

        // This is exactly the query the client dashboard and agent panel use.
        $listed = MatchGame::with(['markets' => fn ($q) => $q->where('status', 'open')])
            ->where('status', 'live')
            ->whereHas('sport', fn ($sport) => $sport->where('slug', 'cricket'))
            ->get();

        $this->assertTrue($listed->contains(fn (MatchGame $row) => $row->id === $game->id));
        $this->assertSame(1, $game->markets()->where('status', 'open')->count());
    }

    public function test_the_match_page_renders_the_provider_score_for_a_game(): void
    {
        $this->fake();

        app(CricketLiveApiSync::class)->run(true);

        $game = MatchGame::where('provider', 'cricketliveapi')
            ->where('provider_match_id', 'cl-92411')
            ->firstOrFail();

        $this->actingAs($this->user())
            ->get(route('matches.show', $game))
            ->assertOk()
            ->assertSee('Match winner')
            ->assertSee('187');
    }

    public function test_the_client_dashboard_shows_provider_matches_and_markets(): void
    {
        $this->fake();
        app(CricketLiveApiSync::class)->run(true);

        $this->actingAs($this->user('client'))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Australia')
            ->assertSee('England');
    }

    public function test_the_admin_match_panel_lists_provider_matches(): void
    {
        $this->fake();
        app(CricketLiveApiSync::class)->run(true);

        $this->actingAs($this->user('admin'))
            ->get('/admin/matches')
            ->assertOk()
            ->assertSee('Australia')
            ->assertSee('England');
    }

    public function test_the_agent_match_panel_lists_provider_matches(): void
    {
        $this->fake();
        app(CricketLiveApiSync::class)->run(true);

        // The agent table renders team names in upper case.
        $this->actingAs($this->user('agent'))
            ->get('/agent/matches')
            ->assertOk()
            ->assertSee('AUSTRALIA')
            ->assertSee('ENGLAND');
    }

    private function user(string $role = 'client'): User
    {
        return User::create([
            'name' => 'Panel Viewer',
            'username' => 'viewer'.random_int(1000, 9999),
            'email' => 'viewer'.random_int(1000, 9999).'@example.test',
            'password' => 'Password@123',
            'role' => $role,
            'status' => 'active',
            'balance' => 1000,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $scorecard
     */
    private function fake(?array $scorecard = null, bool $liveHasInnings = true): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);

        Http::fake(function (Request $request) use ($scorecard, $liveHasInnings) {
            $url = $request->url();

            $this->assertStringStartsWith('https://cricketliveapi.com/api/v1', $url);

            if (str_ends_with($url, '/cricket/matches/live')) {
                // Real live payload: first_team/second_team with structured innings.
                return Http::response(['success' => true, 'type' => 'live', 'count' => 1, 'data' => [
                    [
                        'match_id' => 92411,
                        'title' => 'India vs Australia',
                        'format' => 'T20',
                        'venue' => 'Wankhede Stadium',
                        'series_name' => 'India tour of Australia',
                        'status' => 'In Progress',
                        'status_detail' => '',
                        'date' => now()->utc()->subHour()->format('M d, H:i').' GMT',
                        'first_team' => [
                            'full_name' => 'India',
                            'name' => 'IND',
                            'score' => $liveHasInnings ? '187/3 (18.4 ov)' : '',
                            'innings' => $liveHasInnings
                                ? [['runs' => 187, 'wickets' => 3, 'overs' => 18.4]]
                                : [],
                        ],
                        'second_team' => [
                            'full_name' => 'Australia',
                            'name' => 'AUS',
                            'score' => '',
                            'innings' => [],
                        ],
                    ],
                ]]);
            }

            if (str_ends_with($url, '/cricket/matches/upcoming')) {
                return Http::response(['success' => true, 'type' => 'upcoming', 'count' => 1, 'data' => [
                    [
                        'match_id' => 92500,
                        'title' => 'England vs India',
                        'format' => 'Test',
                        'venue' => "Lord's",
                        'series_name' => 'England vs India',
                        'status' => 'Preview',
                        'status_detail' => 'Match starts at Dec 12, 10:30 GMT',
                        'date' => 'Dec 12, 10:30 GMT',
                        'first_team' => ['full_name' => 'England', 'innings' => []],
                        'second_team' => ['full_name' => 'India', 'innings' => []],
                    ],
                ]]);
            }

            if (preg_match('#/cricket/match/(\d+)/scorecard$#', $url) === 1) {
                return Http::response($scorecard ?? [
                    'success' => true,
                    'data' => [
                        'match_id' => 92411,
                        'innings' => [[
                            'bat_team' => 'India',
                            'bowl_team' => 'Australia',
                            'score' => '187/3 (28.4 ov)',
                            'run_rate' => 4.15,
                            'batsmen' => [
                                ['player_id' => 1, 'name' => 'R. Sharma', 'runs' => 68, 'balls' => 41, 'fours' => 7, 'sixes' => 3, 'strike_rate' => 165.8],
                            ],
                            'bowlers' => [
                                ['name' => 'M. Starc', 'overs' => 4, 'maidens' => 0, 'runs' => 38, 'wickets' => 2],
                            ],
                            'fall_of_wickets' => ['1-22 (Gill, 3.1 ov)'],
                        ]],
                    ],
                ]);
            }

            return Http::response(['success' => false, 'message' => 'Not found.'], 404);
        });
    }
}
