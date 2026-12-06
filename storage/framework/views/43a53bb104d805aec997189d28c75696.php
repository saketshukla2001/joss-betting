<?php if(setting_enabled('cricket_feed_enabled', true)): ?>
<?php
    $cricketBoardUrl = route('cricket.board');
    $mode = $mode ?? 'home';
?>

<div class="section-head">
    <div>
        <h2>Live cricket</h2>
        <p>Live scores refresh on their own. A card marked LIVE DEMO is simulated and is not a Cricbuzz match.</p>
    </div>
    <a class="link-more" href="<?php echo e(route('cricket.index')); ?>">All cricket →</a>
</div>

<div class="cricket-board"
     data-cricket-board
     data-endpoint="<?php echo e($cricketBoardUrl); ?>"
     data-mode="<?php echo e($mode); ?>">
    <div class="cricket-skeleton" aria-hidden="true">
        <div class="cricket-skeleton__card"></div>
        <div class="cricket-skeleton__card"></div>
        <div class="cricket-skeleton__card"></div>
    </div>
</div>

<?php if (! $__env->hasRenderedOnce('cc8ea0cf-3e23-439b-8501-abb5d9b4e353')): $__env->markAsRenderedOnce('cc8ea0cf-3e23-439b-8501-abb5d9b4e353'); ?>
    <?php $__env->startPush('scripts'); ?>
        <script src="<?php echo e(asset('js/cricket-live.js')); ?>?v=5" defer></script>
    <?php $__env->stopPush(); ?>
<?php endif; ?>
<?php endif; ?>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/cricket-section.blade.php ENDPATH**/ ?>