<div class="card mb-20">
    <div class="card__head">
        <div>
            <h3>Score</h3>
            <p>{{ $score->score_text ?: ($score->status_label ?: 'Live score') }}</p>
        </div>
        <span class="badge {{ $score->completed ? 'badge--muted' : 'badge--live' }}">{{ $score->status_label ?: 'Live' }}</span>
    </div>
    <div class="card__body">
        @if($score->venue)
            <p class="cricket-status">{{ $score->venue }}</p>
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

        @foreach(array_slice(is_array($score->commentary) ? $score->commentary : [], 0, 4) as $ball)
            @if(is_array($ball) && !empty($ball['text']))
                <p class="cricket-status">
                    @if(!empty($ball['over'])){{ $ball['over'] }} · @endif{{ $ball['text'] }}
                </p>
            @endif
        @endforeach
    </div>
</div>
