<?php $__env->startSection('title', ucfirst($direction).' · '.$user->username); ?>

<?php $__env->startSection('content'); ?>
    <div class="classic-form-header">
        <span><?php echo e(strtoupper($direction)); ?> · <?php echo e(strtoupper($user->username)); ?></span>
        <a class="classic-back-btn classic-back-btn--light" href="<?php echo e(route('admin.hierarchy.index', $level)); ?>">Back</a>
    </div>

    <div class="classic-form-card" style="margin-top:0;max-width:820px">
        <div class="info-list" style="margin-bottom:16px">
            <li><span>Account</span><strong><?php echo e($user->name); ?> (<?php echo e($user->username); ?>)</strong></li>
            <li><span>Role</span><strong><?php echo e($config['label']); ?></strong></li>
            <li><span>Code</span><strong><?php echo e($user->agent_code); ?></strong></li>
            <li><span>Current coins</span><strong><?php echo e(number_format($user->balance, 2)); ?></strong></li>
        </div>

        <form method="POST" action="<?php echo e(route('admin.hierarchy.cash.store', [$level, $user])); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="direction" value="<?php echo e($direction); ?>">

            <div class="field">
                <label for="amount">Amount (coins)</label>
                <input class="input" id="amount" name="amount" type="number" min="1" step="1" required>
            </div>
            <div class="field">
                <label for="note">Note</label>
                <input class="input" id="note" name="note" required placeholder="Reason / reference">
            </div>
            <button class="btn btn--primary" type="submit"><?php echo e(ucfirst($direction)); ?> coins</button>
        </form>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/admin/hierarchy/cash.blade.php ENDPATH**/ ?>