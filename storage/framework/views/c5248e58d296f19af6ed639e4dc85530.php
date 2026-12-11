<div class="card mb-20">
    <div class="card__head">
        <div>
            <h3>Score</h3>
            <p><?php echo e($score->event_status_info ?: ($score->event_status ?: 'Live score')); ?></p>
        </div>
        <span class="badge <?php echo e($score->completed ? 'badge--muted' : 'badge--live'); ?>"><?php echo e($score->event_status ?: 'Live'); ?></span>
    </div>
    <div class="card__body">
        <?php if($score->batting_team): ?>
            <p class="cricket-status">Batting <?php echo e($score->batting_team); ?><?php if($score->bowling_team): ?> · Bowling <?php echo e($score->bowling_team); ?><?php endif; ?></p>
        <?php endif; ?>

        <?php $__empty_1 = true; $__currentLoopData = $score->innings ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $inning): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="cricket-row">
                <span class="cricket-row__team"><?php echo e($inning['team'] ?? '—'); ?></span>
                <span class="cricket-row__score">
                    <?php echo e($inning['runs'] ?? '—'); ?><?php if(isset($inning['wickets'])): ?>/<?php echo e($inning['wickets']); ?><?php endif; ?>
                    <?php if(!empty($inning['overs'])): ?><span class="cricket-row__overs"><?php echo e($inning['overs']); ?> ov</span><?php endif; ?>
                </span>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <?php if($score->home_final || $score->away_final): ?>
                <?php if($score->home_final): ?>
                    <div class="cricket-row">
                        <span class="cricket-row__team"><?php echo e($score->home_team ?: 'Home'); ?></span>
                        <span class="cricket-row__score"><?php echo e($score->home_final); ?></span>
                    </div>
                <?php endif; ?>
                <?php if($score->away_final): ?>
                    <div class="cricket-row">
                        <span class="cricket-row__team"><?php echo e($score->away_team ?: 'Away'); ?></span>
                        <span class="cricket-row__score"><?php echo e($score->away_final); ?></span>
                    </div>
                <?php endif; ?>
                <p class="text-muted" style="font-size:.75rem">Totals published by the provider. Verified innings are not available yet.</p>
            <?php else: ?>
                <p class="text-muted">The provider has not published an innings total yet.</p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if(is_array($score->latest_wicket) && !empty($score->latest_wicket['score'])): ?>
            <p class="cricket-status">Wicket <?php echo e($score->latest_wicket['score']); ?><?php if(!empty($score->latest_wicket['fall'])): ?> · <?php echo e($score->latest_wicket['fall']); ?><?php endif; ?></p>
        <?php endif; ?>

        <?php $__currentLoopData = array_slice(is_array($score->recent_posts) ? $score->recent_posts : [], 0, 4); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $post): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php if(is_array($post) && !empty($post['post']) && str_contains($post['post'], ' ')): ?>
                <p class="cricket-status"><?php echo e($post['post']); ?></p>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
</div>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/api-cricket-score.blade.php ENDPATH**/ ?>