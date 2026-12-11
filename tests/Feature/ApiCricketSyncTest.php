<?php

namespace Tests\Feature;

use App\Models\ApiCricketDelivery;
use App\Models\User;
use App\Models\ApiCricketMatch;
use App\Models\ApiCricketWicket;
use App\Models\Market;
use App\Services\Cricket\ApiCricketParser;
use App\Services\Cricket\ApiCricketSync;
use App\Services\Cricket\Markets\CricketMarketCycle;
use App\Services\Cricket\Markets\OverClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ApiCricketSyncTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'cricket-secret-key';

    /** @var array<int, string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Config::set('services.api_cricket.key', self::KEY);
        Config::set('services.api_cricket.base_url', 'https://apiv2.api-cricket.com/cricket/');
        Config::set('services.api_cricket.timeout', 30);
        Config::set('services.api_cricket.connect_timeout', 5);
        Config::set('services.api_cricket.poll_seconds', 50);
        Config::set('services.api_cricket.events_seconds', 300);
        Config::set('services.api_cricket.backoff_seconds', 300);
        Config::set('services.cricbuzz.key', null);
        Config::set('services.cricbuzz.match_ids', []);
    }

    public function test_live_sync_stores_consecutive_deliveries_and_ignores_duplicates(): void
    {
        $body = $this->liveBody($this->comments());
        $this->fake(function (array $query) use ($body) {
            return ($query['method'] ?? '') === 'get_livescore' ? $body : ['success' => 1, 'result' => []];
        });

        $first = app(ApiCricketSync::class)->run(true);

        $this->assertNull($first['error']);
        $this->assertSame(5, $first['deliveries']);
        $this->assertSame(1, $first['wickets']);
        $this->assertSame(5, ApiCricketDelivery::count());
        $this->assertSame(1, ApiCricketWicket::count());
        $this->assertDatabaseHas('cricket_api_deliveries', ['runs' => 0, 'post' => 'Starc to Kohli, no run', 'uncertain' => 0]);
        $this->assertDatabaseHas('cricket_api_deliveries', ['runs' => 4, 'post' => 'Starc to Kohli, 4 runs', 'uncertain' => 0]);
        $this->assertDatabaseHas('cricket_api_deliveries', ['runs' => 6, 'post' => 'Starc to Kohli, 6 runs', 'uncertain' => 0]);
        $this->assertDatabaseHas('cricket_api_deliveries', ['runs' => 1, 'post' => 'Starc to Rohit, wide', 'uncertain' => 0]);
        $this->assertDatabaseHas('cricket_api_deliveries', ['runs' => 1, 'post' => 'Starc to Rohit, no ball', 'uncertain' => 0]);
        $this->assertDatabaseHas('cricket_api_wickets', [
            'bowler' => 'Starc',
            'batsman' => 'run out (Maxwell) 12',
            'score' => '10/1',
            'fall' => '2.1 ov',
        ]);
        $this->assertSame('(w 1, nb 1, b 0, lb 1)', ApiCricketMatch::first()->extras_text);

        $again = app(ApiCricketSync::class)->run(true);

        $this->assertSame(0, $again['deliveries']);
        $this->assertSame(0, $again['wickets']);
        $this->assertSame(5, ApiCricketDelivery::count());

        $extra = $this->comments();
        array_unshift($extra, $this->comment('2', '3.2', '1', 'Starc to Kohli, 1 run'));
        $this->fake(function (array $query) use ($extra) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($extra, '10 ( 3.2 )', '10/1')
                : ['success' => 1, 'result' => []];
        });

        $third = app(ApiCricketSync::class)->run(true);

        $this->assertSame(1, $third['deliveries']);
        $this->assertSame(6, ApiCricketDelivery::count());
        $this->assertSame(1, ApiCricketDelivery::where('post', 'Starc to Kohli, no run')->count());
    }

    public function test_over_completion_treats_the_sixth_ball_as_the_same_boundary_as_the_next_over(): void
    {
        $comments = [$this->comment('6', '3.6', '1', 'Starc to Kohli, 1 run')];
        $parsed = app(ApiCricketParser::class)->event($this->liveBody($comments, '40 ( 4.0 )', '40/1')['result'][0]);

        $this->assertFalse($parsed['commentary_ahead']);

        $junk = app(ApiCricketParser::class)->event($this->liveBody([
            $this->comment('1', '1', '1', '1'),
            $this->comment('2', '0.2', '0', 'Vlaeminck to Lanning'),
        ])['result'][0]);

        $this->assertTrue($junk['deliveries'][0]['uncertain']);
        $this->assertSame('Vlaeminck to Lanning', $junk['recent_posts'][0]['post']);
        $this->assertSame('4.0', $parsed['market_innings'][0]['overs']);
        $this->assertSame(
            OverClock::parse('3.6'),
            OverClock::parse('4.0')
        );
    }

    public function test_innings_change_is_stored_as_a_second_verified_innings(): void
    {
        $this->fake(function (array $query) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->secondInningsBody()
                : ['success' => 1, 'result' => []];
        });

        app(ApiCricketSync::class)->run(true);

        $match = ApiCricketMatch::firstOrFail();
        $this->assertCount(2, $match->market_innings);
        $this->assertSame('Australia', $match->batting_team);
        $this->assertSame('India', $match->bowling_team);
        $this->assertSame('Australia 1 INN', $match->current_innings);
        $this->assertTrue($match->market_ready);
    }

    public function test_duplicate_response_is_not_polled_again_inside_the_interval(): void
    {
        $sent = 0;
        $this->fake(function (array $query) use (&$sent) {
            $sent++;

            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($this->comments())
                : ['success' => 1, 'result' => []];
        });

        app(ApiCricketSync::class)->run(false);
        $afterFirst = $sent;
        $skipped = app(ApiCricketSync::class)->run(false);

        $this->assertSame($afterFirst, $sent);
        $this->assertSame('API-Cricket was polled recently.', $skipped['skipped']);
        $this->assertGreaterThanOrEqual(1, $afterFirst);
    }

    public function test_timeout_and_rate_limit_keep_the_key_out_of_logs_and_do_not_invent_balls(): void
    {
        $this->captureLogs();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () {
            throw new ConnectionException('cURL error APIkey='.self::KEY.' timed out');
        });

        $timeout = app(ApiCricketSync::class)->run(true);

        $this->assertSame('timeout', $timeout['error']);
        $this->assertSame(0, ApiCricketDelivery::count());
        $this->assertStringNotContainsString(self::KEY, implode("\n", $this->logged));

        Cache::flush();
        $this->captureLogs();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $request) {
            $this->assertStringContainsString('APIkey='.self::KEY, $request->url());

            return Http::response('slow down '.self::KEY, 429);
        });

        $limited = app(ApiCricketSync::class)->run(true);
        $retry = app(ApiCricketSync::class)->run(true);

        $this->assertSame('rate_limited', $limited['error']);
        $this->assertSame('rate_limited', $retry['error']);
        Http::assertSentCount(1);
        $this->assertSame(0, ApiCricketDelivery::count());
        $this->assertStringNotContainsString(self::KEY, implode("\n", $this->logged));
    }

    public function test_completed_match_comes_from_events_without_settling_on_commentary(): void
    {
        $finished = $this->liveBody([$this->comment('6', '20.0', '1', 'finished comment')], '180 ( 20.0 )', '180/10', [
            'event_status' => 'Finished',
            'event_status_info' => 'India won by 20 runs',
            'event_live' => '0',
            'event_home_final_result' => '180',
            'event_away_final_result' => '160',
        ])['result'][0];
        $finished['wickets']['India 1 INN'][0]['score'] = '180/10';

        $this->fake(function (array $query) use ($finished) {
            if (($query['method'] ?? '') === 'get_events') {
                return ['success' => 1, 'result' => [$finished]];
            }

            return ['success' => 1, 'result' => []];
        });

        app(ApiCricketSync::class)->run(true);

        $match = ApiCricketMatch::where('event_key', '501')->firstOrFail();
        $this->assertTrue($match->completed);
        $this->assertSame('Finished', $match->event_status);
        $this->assertSame(1, ApiCricketDelivery::count());

        Cache::put('cricbuzz:board', [
            'generated_at' => now()->toIso8601String(),
            'live' => [],
            'upcoming' => [],
            'results' => [],
            'errors' => [],
        ], 60);

        $summary = app(CricketMarketCycle::class)->run();

        $this->assertSame(0, $summary['generated']);
        $this->assertSame(0, Market::count());
    }

    public function test_board_shows_commentary_and_suspends_markets_until_the_total_catches_up(): void
    {
        $this->fake(function (array $query) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($this->comments())
                : ['success' => 1, 'result' => []];
        });
        app(ApiCricketSync::class)->run(true);

        $sent = count(Http::recorded());
        $this->actingAs(User::create([
            'name' => 'Viewer',
            'username' => 'boardviewer',
            'email' => 'boardviewer@example.test',
            'password' => 'Password@123',
            'role' => 'client',
            'status' => 'active',
        ]));
        $response = $this->getJson(route('cricket.board'))->assertOk();
        $this->assertCount($sent, Http::recorded());
        $this->assertStringNotContainsString(self::KEY, $response->getContent());
        $response->assertSee('Starc to Kohli, no run', false);
        $payload = $response->json();
        $card = collect($payload['live'])->firstWhere('provider', 'api_cricket');
        $this->assertNotNull($card);
        $this->assertFalse($card['ball_feed']);
        $this->assertSame('India', $card['batting_team']);
        $this->assertSame('Australia', $card['bowling_team']);
        $this->assertSame('10/1', $card['latest_wicket']['score']);
        $this->assertStringContainsString('/matches/', $card['url']);

        $game = \App\Models\MatchGame::where('provider', 'api_cricket')->where('provider_match_id', 'ac-501')->firstOrFail();
        $this->get(route('matches.show', $game))
            ->assertOk()
            ->assertSee('Match winner')
            ->assertSee('India')
            ->assertSee('Australia')
            ->assertSee('Starc to Kohli, no run');

        $this->prepareMarkets();
        $opened = app(CricketMarketCycle::class)->run();
        $this->assertSame(2, $opened['generated']);
        $this->assertSame(0, Market::where('name', 'like', '%six%')->count());
        $this->assertSame(0, Market::where('name', 'like', '%next 6%')->count());

        $ahead = $this->comments();
        array_unshift($ahead, $this->comment('1', '3.1', '1', 'Starc to Kohli, 1 run'));
        $this->fake(function (array $query) use ($ahead) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($ahead)
                : ['success' => 1, 'result' => []];
        });
        app(ApiCricketSync::class)->run(true);
        app(CricketMarketCycle::class)->run();

        $this->assertTrue(ApiCricketMatch::first()->commentary_ahead);
        $this->assertSame(2, Market::where('status', 'suspended')->count());

        $this->fake(function (array $query) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($this->comments())
                : ['success' => 1, 'result' => []];
        });
        app(ApiCricketSync::class)->run(true);
        app(CricketMarketCycle::class)->run();

        $this->assertSame(0, Market::where('status', 'suspended')->count());
        $this->assertSame(3, Market::where('status', 'open')->count());

        $this->fake(function (array $query) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->secondInningsBody()
                : ['success' => 1, 'result' => []];
        });
        app(ApiCricketSync::class)->run(true);
        $voided = app(CricketMarketCycle::class)->run();

        $this->assertSame(2, $voided['voided']);
        $this->assertSame(2, Market::where('status', 'void')->count());
    }

    public function test_cancelled_and_not_started_matches_are_not_shown_as_live(): void
    {
        $this->fake(function (array $query) {
            if (($query['method'] ?? '') === 'get_livescore') {
                $live = $this->liveBody($this->comments());
                $live['result'][0]['event_status'] = 'Cancelled';

                return $live;
            }

            $scheduled = $this->liveBody([], '0 ( 0.0 )', '');
            $scheduled['result'][0]['event_key'] = '502';
            $scheduled['result'][0]['event_status'] = null;
            $scheduled['result'][0]['event_live'] = '0';
            $scheduled['result'][0]['event_service_home'] = '';
            $scheduled['result'][0]['comments'] = [];
            $scheduled['result'][0]['wickets'] = [];
            $scheduled['result'][0]['extra'] = [];

            return $scheduled;
        });

        app(ApiCricketSync::class)->run(true);

        $cards = app(\App\Services\Cricket\Providers\ApiCricketProvider::class)->cards();
        $byId = collect($cards)->keyBy('id');

        $this->assertSame('result', $byId['ac-501']['kind']);
        $this->assertSame('Cancelled', $byId['ac-501']['status']);
        $this->assertSame('upcoming', $byId['ac-502']['kind']);
        $this->assertFalse($byId['ac-502']['ball_feed']);
    }

    public function test_sync_command_reports_a_stored_match(): void
    {
        $this->fake(function (array $query) {
            return ($query['method'] ?? '') === 'get_livescore'
                ? $this->liveBody($this->comments())
                : ['success' => 1, 'result' => []];
        });

        $this->artisan('cricket:api-sync', ['--force' => true])
            ->assertOk()
            ->expectsOutputToContain('"matches":1');

        $this->assertSame('501', ApiCricketMatch::first()->event_key);
    }

    private function captureLogs(): void
    {
        $this->logged = [];
        Log::listen(function ($event) {
            $this->logged[] = $event->message.' '.json_encode($event->context);
        });
    }

    /**
     * @param  callable(array<string, string>): array<string, mixed>  $payload
     */
    private function fake(callable $payload): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $request) use ($payload) {
            $this->assertStringStartsWith('https://apiv2.api-cricket.com/cricket/', $request->url());
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $this->assertSame(self::KEY, $query['APIkey'] ?? null);

            return Http::response($payload($query));
        });
    }

    private function prepareMarkets(): void
    {
        \App\Models\Setting::set('cricket_ai_markets_enabled', '1');
        \App\Models\Setting::set('cricket_ai_approval_required', '0');
        \App\Models\Setting::set('cricket_ai_use_model', '0');
        \App\Models\Setting::set('cricket_discovery_mode', '0');
        \App\Models\Setting::set('cricket_feed_enabled', '1');
        \App\Models\Setting::set('cricket_board_enabled', '1');
        Cache::put('cricbuzz:board', [
            'generated_at' => now()->toIso8601String(),
            'live' => [],
            'upcoming' => [],
            'results' => [],
            'errors' => [],
        ], 120);
        Cache::forget('cricket:markets:last-generation');
    }

    /**
     * @param  array<int, array<string, string>>  $comments
     * @param  array<string, string>  $overrides
     * @return array<string, mixed>
     */
    private function liveBody(array $comments, string $total = '10 ( 3.0 )', string $service = '10/1', array $overrides = []): array
    {
        $event = [
            'event_key' => '501',
            'event_date_start' => '2026-12-02',
            'event_date_stop' => '2026-12-02',
            'event_time' => '14:00',
            'event_home_team' => 'India',
            'home_team_key' => '11',
            'event_away_team' => 'Australia',
            'away_team_key' => '12',
            'event_service_home' => $service,
            'event_service_away' => '',
            'event_home_final_result' => '',
            'event_away_final_result' => '',
            'event_home_rr' => '6.50',
            'event_away_rr' => null,
            'event_status' => 'In Progress',
            'event_status_info' => 'India trail by 10 runs',
            'league_name' => 'Test Series',
            'league_key' => '9',
            'event_live' => '1',
            'event_type' => 'T20',
            'event_toss' => 'India, elected to bat first',
            'event_stadium' => 'Wankhede',
            'scorecard' => [
                'India 1 INN' => [[
                    'innings' => 'India 1 INN',
                    'player' => 'Virat Kohli',
                    'type' => 'Batsman',
                    'status' => 'not out',
                    'R' => '8',
                    'B' => '6',
                ]],
            ],
            'comments' => ['Live' => $comments],
            'wickets' => [
                'India 1 INN' => [[
                    'innings' => 'India 1 INN',
                    'fall' => '2.1 ov',
                    'balwer' => 'Starc',
                    'batsman' => 'run out (Maxwell) 12',
                    'score' => '10/1',
                ]],
            ],
            'extra' => [
                'India 1 INN' => [
                    'innings' => 'India 1 INN',
                    'text' => '(w 1, nb 1, b 0, lb 1)',
                    'total' => $total,
                ],
            ],
        ];

        return ['success' => 1, 'result' => [array_replace($event, $overrides)]];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondInningsBody(): array
    {
        $body = $this->liveBody([$this->comment('2', '1.2', '1', 'Bumrah to Head, 1 run')], '5 ( 1.2 )', '');
        $event = $body['result'][0];
        $event['event_service_home'] = '';
        $event['event_service_away'] = '5/0';
        $event['extra']['Australia 1 INN'] = [
            'innings' => 'Australia 1 INN',
            'text' => '(lb 1)',
            'total' => '5 ( 1.2 )',
        ];
        $event['extra']['India 1 INN']['total'] = '10 ( 3.0 )';
        $body['result'][0] = $event;

        return $body;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function comments(): array
    {
        return [
            $this->comment('6', '3.0', '0', 'Starc to Kohli, no run'),
            $this->comment('6', '2.6', '4', 'Starc to Kohli, 4 runs'),
            $this->comment('5', '2.5', '6', 'Starc to Kohli, 6 runs'),
            $this->comment('4', '2.4', '1', 'Starc to Rohit, wide'),
            $this->comment('4', '2.4', '1', 'Starc to Rohit, no ball'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function comment(string $ball, string $overs, string $runs, string $post): array
    {
        return [
            'innings' => 'Live',
            'balls' => $ball,
            'overs' => $overs,
            'ended' => 'No',
            'runs' => $runs,
            'post' => $post,
        ];
    }
}
