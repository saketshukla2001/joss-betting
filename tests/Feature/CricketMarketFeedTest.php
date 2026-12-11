<?php

namespace Tests\Feature;

use App\Models\ApiCricketMatch;
use App\Models\CricketLiveApiMatch;
use App\Models\MatchGame;
use App\Models\Setting;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The score strip on every cricket card is fed by /api/cricket-markets.
 *
 * Regression: the feed only returned matches that carried an AI Yes/No rule, so
 * an ordinary card stayed on its placeholder text forever instead of showing the
 * live score.
 */
class CricketMarketFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Setting::flushCache();
        Setting::set('cricket_live_api_enabled', '1');
    }

    public function test_a_provider_card_gets_its_score_without_any_ai_market(): void
    {
        $game = $this->game('cricketliveapi', 'cl-92411', 'live');

        CricketLiveApiMatch::create([
            'match_id' => 92411,
            'label' => 'India vs Australia',
            'team1' => 'India',
            'team2' => 'Australia',
            'status' => 'live',
            'status_group' => 'live',
            'status_label' => 'Live',
            'play_state' => 'in_play',
            'innings' => [
                ['team' => 'India', 'runs' => 187, 'wickets' => 3, 'overs' => '18.4'],
            ],
            'market_ready' => true,
            'completed' => false,
            'stale' => false,
            'fetched_at' => now(),
        ]);

        $body = $this->feed();

        $row = collect($body['matches'])->firstWhere('match_id', $game->id);

        $this->assertNotNull($row, 'The cricket card must appear in the feed.');
        $this->assertSame(187, $row['runs']);
        $this->assertSame(3, $row['wickets']);
        $this->assertSame('18.4', $row['overs']);
        $this->assertSame('India', $row['batting_team']);
    }

    public function test_a_cricbuzz_card_reads_its_score_from_the_cached_board(): void
    {
        Cache::put('cricbuzz:board', [
            'generated_at' => now()->toIso8601String(),
            'live' => [[
                'id' => 77,
                'label' => 'India vs Australia',
                'team1' => 'India',
                'team2' => 'Australia',
                'status' => 'India need 45 runs',
                'status_raw' => 'India need 45 runs',
                'status_group' => 'live',
                'kind' => 'live',
                'innings' => [
                    ['team' => 'Australia', 'runs' => 210, 'wickets' => 6, 'overs' => '20'],
                    ['team' => 'India', 'runs' => 166, 'wickets' => 4, 'overs' => '16.2'],
                ],
                'crr' => '10.20',
                'stale' => false,
                'fetched_at' => now()->toIso8601String(),
            ]],
            'upcoming' => [],
            'results' => [],
            'errors' => [],
        ], 120);

        $game = $this->game('cricbuzz', '77', 'live');

        $row = collect($this->feed()['matches'])->firstWhere('match_id', $game->id);

        $this->assertNotNull($row);
        $this->assertSame(166, $row['runs']);
        $this->assertSame(4, $row['wickets']);
        $this->assertSame('16.2', $row['overs']);
    }


    public function test_an_api_cricket_card_falls_back_to_the_published_totals(): void
    {
        $game = $this->game('api_cricket', 'ac-26653', 'live');

        ApiCricketMatch::create([
            'event_key' => '26653',
            'home_team' => 'Mountaineers',
            'away_team' => 'Matabeleland Tuskers',
            'home_final' => '372/8d',
            'away_final' => null,
            'event_status' => 'Stumps',
            'event_status_info' => 'Day 2 - Tuskers trail by 219 runs.',
            'event_live' => '1',
            'innings' => [],
            'market_innings' => [],
            'market_ready' => false,
            'completed' => false,
            'stale' => false,
            'fetched_at' => now(),
        ]);

        $row = collect($this->feed()['matches'])->firstWhere('match_id', $game->id);

        $this->assertNotNull($row);
        $this->assertNull($row['runs']);
        $this->assertSame('372/8d', $row['home_final']);
        $this->assertSame('Mountaineers', $row['home_team']);
    }

    public function test_an_upcoming_card_is_listed_without_a_score(): void
    {
        $game = $this->game('cricketliveapi', 'cl-5001', 'upcoming');

        CricketLiveApiMatch::create([
            'match_id' => 5001,
            'label' => 'England vs India',
            'team1' => 'England',
            'team2' => 'India',
            'status' => 'scheduled',
            'status_group' => 'upcoming',
            'status_label' => 'Scheduled',
            'play_state' => 'upcoming',
            'innings' => [],
            'market_ready' => false,
            'completed' => false,
            'stale' => false,
            'fetched_at' => now(),
        ]);

        $row = collect($this->feed()['matches'])->firstWhere('match_id', $game->id);

        $this->assertNotNull($row);
        $this->assertNull($row['runs']);
        $this->assertNotSame('', (string) $row['status']);
    }

    public function test_a_football_match_is_not_sent_to_the_cricket_feed(): void
    {
        $football = Sport::create([
            'name' => 'Football',
            'slug' => 'football',
            'icon' => '⚽',
            'active' => true,
            'sort_order' => 3,
        ]);

        $game = MatchGame::create([
            'sport_id' => $football->id,
            'league' => 'Premier League',
            'home_team' => 'Arsenal',
            'away_team' => 'Chelsea',
            'start_time' => now(),
            'status' => 'live',
            'featured' => false,
        ]);

        $ids = array_column($this->feed()['matches'], 'match_id');

        $this->assertNotContains($game->id, $ids);
    }

    private function game(string $provider, string $providerMatchId, string $status): MatchGame
    {
        $sport = Sport::firstOrCreate(
            ['slug' => 'cricket'],
            ['name' => 'Cricket', 'icon' => '🏏', 'active' => true, 'sort_order' => 2]
        );

        return MatchGame::create([
            'sport_id' => $sport->id,
            'league' => 'Cricket',
            'home_team' => 'India',
            'away_team' => 'Australia',
            'start_time' => $status === 'live' ? now() : now()->addDay(),
            'status' => $status,
            'featured' => false,
            'provider' => $provider,
            'provider_match_id' => $providerMatchId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function feed(): array
    {
        $user = User::create([
            'name' => 'Feed Viewer',
            'username' => 'feed'.random_int(1000, 9999),
            'email' => 'feed'.random_int(1000, 9999).'@example.test',
            'password' => 'Password@123',
            'role' => 'client',
            'status' => 'active',
            'balance' => 1000,
        ]);

        $response = $this->actingAs($user)->getJson(route('cricket.markets.feed'));
        $response->assertOk();

        return $response->json();
    }
}
