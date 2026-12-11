<div class="card mb-20">
    <div class="card__head">
        <div>
            <h3>Score</h3>
            <p><?php echo e($score->score_text ?: ($score->status_label ?: 'Live score')); ?></p>
        </div>
        <span class="badge <?php echo e($score->completed ? 'badge--muted' : 'badge--live'); ?>"><?php echo e($score->status_label ?: 'Live'); ?></span>
    </div>
    <div class="card__body">
        <?php if($score->venue): ?>
            <p class="cricket-status"><?php echo e($score->venue); ?></p>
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
            <p class="text-muted">The provider has not published an innings total yet.</p>
        <?php endif; ?>

        <?php $__currentLoopData = array_slice(is_array($score->commentary) ? $score->commentary : [], 0, 4); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ball): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php if(is_array($ball) && !empty($ball['text'])): ?>
                <p class="cricket-status">
                    <?php if(!empty($ball['over'])): ?><?php echo e($ball['over']); ?> · <?php endif; ?><?php echo e($ball['text']); ?>

                </p>
            <?php endif; ?>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
</div>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/cricketliveapi-score.blade.php ENDPATH**/ ?>