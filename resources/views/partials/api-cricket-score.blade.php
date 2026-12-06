<div class="card mb-20">
    <div class="card__head">
        <div>
            <h3>Score</h3>
            <p>{{ $score->event_status_info ?: ($score->event_status ?: 'Live score') }}</p>
        </div>
        <span class="badge {{ $score->completed ? 'badge--muted' : 'badge--live' }}">{{ $score->event_status ?: 'Live' }}</span>
    </div>
    <div class="card__body">
        @if($score->batting_team)
            <p class="cricket-status">Batting {{ $score->batting_team }}@if($score->bowling_team) · Bowling {{ $score->bowling_team }}@endif</p>
        @endif

        @forelse($score->innings ?? [] as $inning)
            <div class="cricket-row">
                <span class="cricket-row__team">{{ $inning['team'] ?? '—' }}</span>
                <span class="cricket-row__score">
                    {{ $inning['runs'] ?? '—' }}@if(isset($inning['wickets']))/{{ $inning['wickets'] }}@endif
                    @if(!empty($inning['overs']))<span class="cricket-row__overs">{{ $inning['overs'] }} ov</span>@endif
                </span>
            </div>
        @empty
            <p class="text-muted">The provider has not published an innings total yet.</p>
        @endforelse

        @if(is_array($score->latest_wicket) && !empty($score->latest_wicket['score']))
            <p class="cricket-status">Wicket {{ $score->latest_wicket['score'] }}@if(!empty($score->latest_wicket['fall'])) · {{ $score->latest_wicket['fall'] }}@endif</p>
        @endif

        @foreach(array_slice(is_array($score->recent_posts) ? $score->recent_posts : [], 0, 4) as $post)
            @if(is_array($post) && !empty($post['post']) && str_contains($post['post'], ' '))
                <p class="cricket-status">{{ $post['post'] }}</p>
            @endif
        @endforeach
    </div>
</div>
