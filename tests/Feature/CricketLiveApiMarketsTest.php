<?php

namespace Tests\Feature;

use App\Models\CricketLiveApiMatch;
use App\Models\Market;
use App\Models\MatchGame;
use App\Models\Setting;
use App\Services\Cricket\Markets\CricketMarketCycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The AI Yes/No question engine must reach provider matches too.
 *
 * Regression: the provider exposed an empty innings list to the market path
 * (it looked for a market_innings column that this table does not have), so the
 * match state was null and only the plain "Match winner" market ever appeared.
 */
class CricketLiveApiMarketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Setting::flushCache();

        Setting::set('cricket_live_api_enabled', '1');
        Setting::set('cricket_ai_markets_enabled', '1');
        Setting::set('cricket_ai_approval_required', '0');
        Setting::set('cricket_ai_use_model', '0');
        Setting::set('cricket_ai_generation_seconds', '60');
        Setting::set('cricket_ai_templates', 'runs_by_over,over_runs,wicket_in_over');

        // Keep the Cricbuzz board out of the way: this test is about the provider.
        config([
            'services.cricbuzz.key' => null,
            'services.cricbuzz.match_ids' => [],
        ]);
    }

    public function test_the_question_engine_opens_yes_no_markets_for_a_live_provider_match(): void
    {
        $match = $this->match(playState: 'in_play');

        $summary = app(CricketMarketCycle::class)->run();

        $game = MatchGame::withoutGlobalScope('real_money')
            ->where('provider', 'cricketliveapi')
            ->where('provider_match_id', 'cl-178141')
            ->firstOrFail();

        $markets = $game->markets()->get();

        $this->assertGreaterThanOrEqual(1, $summary['generated'], 'The cycle must generate at least one question.');
        $this->assertTrue(
            $markets->contains(fn (Market $market) => $market->selections()->where('result_key', 'yes')->exists()),
            'A Yes/No question market must exist for the provider match.'
        );
        $this->assertGreaterThanOrEqual(2, $markets->count());
        $this->assertTrue($match->fresh()->market_ready);
    }

    public function test_stumps_still_offers_questions_so_the_list_is_not_empty(): void
    {
        $this->match(playState: 'stumps', status: 'Day 1: Stumps');

        $summary = app(CricketMarketCycle::class)->run();

        $this->assertGreaterThanOrEqual(1, $summary['generated']);

        $game = MatchGame::withoutGlobalScope('real_money')
            ->where('provider', 'cricketliveapi')
            ->where('provider_match_id', 'cl-178141')
            ->firstOrFail();

        $this->assertTrue(
            $game->markets()->get()->contains(fn (Market $market) => $market->selections()->where('result_key', 'yes')->exists()),
            'A stopped-but-resumable match should still offer Yes/No questions.'
        );
    }

    public function test_an_interrupted_match_opens_no_questions(): void
    {
        $this->match(playState: 'interrupted', status: 'Rain stopped play');

        $summary = app(CricketMarketCycle::class)->run();

        $this->assertSame(0, $summary['generated']);
        $this->assertSame(
            0,
            \App\Models\CricketMarketRule::where('provider_match_id', 'cl-178141')->count()
        );
    }

    private function match(string $playState, string $status = 'In Progress'): CricketLiveApiMatch
    {
        return CricketLiveApiMatch::create([
            'match_id' => 178141,
            'label' => 'England Lions vs South Africa A',
            'team1' => 'England Lions',
            'team2' => 'South Africa A',
            'format' => 'TEST',
            'venue' => 'LC de Villiers Oval, Pretoria',
            'status' => $status,
            'status_group' => 'live',
            'status_label' => $status,
            'play_state' => $playState,
            'innings' => [
                ['team' => 'England Lions', 'runs' => 119, 'wickets' => 3, 'overs' => '28.4'],
            ],
            'market_ready' => true,
            'completed' => false,
            'stale' => false,
            'absent_polls' => 0,
            'start_time' => now()->subHour(),
            'fetched_at' => now(),
        ]);
    }
}
