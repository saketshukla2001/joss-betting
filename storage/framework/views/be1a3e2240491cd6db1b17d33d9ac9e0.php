<?php $__env->startSection('title', $user->username); ?>

<?php $__env->startSection('content'); ?>
    <div class="classic-level-head mb-14">
        <div class="flex-center" style="gap:12px">
            <span class="avatar avatar--lg" style="background:var(--panel-primary);color:#fff;border:0"><?php echo e($user->initials); ?></span>
            <div>
                <h1><?php echo e($user->name); ?></h1>
                <p style="color:#666;font-size:.8rem;margin:3px 0 0"><?php echo e('@'.$user->username); ?> · <?php echo e($user->agent_code); ?> · <?php echo e(strtoupper($config['label'])); ?></p>
            </div>
        </div>
        <div class="actions-row">
            <span class="badge <?php echo e($user->status === 'active' ? 'badge--success' : 'badge--danger'); ?>"><?php echo e(strtoupper($user->status)); ?></span>
            <a class="btn btn--outline" href="<?php echo e(route('admin.hierarchy.edit', [$level, $user])); ?>">Edit account</a>
            <a class="btn btn--primary" href="<?php echo e(route('admin.cash.index', $level)); ?>">Cash transaction</a>
            <a class="btn btn--ghost" href="<?php echo e(route('admin.hierarchy.index', $level)); ?>">← List</a>
        </div>
    </div>

    <div class="admin-stat-grid">
        <div class="stat">
            <div class="stat__label">Coins</div>
            <div class="stat__value"><?php echo e(number_format($stats['coins'], 0)); ?></div>
        </div>
        <div class="stat">
            <div class="stat__label">Members below</div>
            <div class="stat__value"><?php echo e(number_format($stats['members'])); ?></div>
        </div>
        <div class="stat">
            <div class="stat__label">Turnover</div>
            <div class="stat__value"><?php echo e(number_format($stats['turnover'], 0)); ?></div>
        </div>
        <div class="stat">
            <div class="stat__label">Commission</div>
            <div class="stat__value"><?php echo e(number_format($stats['commission'], 2)); ?></div>
        </div>
    </div>

    <div class="admin-grid-2 mt-14">
        <div class="classic-card" style="margin-top:0">
            <div class="classic-card__head"><span>ACCOUNT DETAILS</span></div>
            <div class="table-wrap">
                <table class="data-table" style="min-width:0">
                    <tbody>
                        <tr><td style="color:#777">Username</td><td class="strong"><?php echo e($user->username); ?></td></tr>
                        <tr><td style="color:#777">Code</td><td><?php echo e($user->agent_code); ?></td></tr>
                        <tr><td style="color:#777">Role</td><td><?php echo e(strtoupper($config['label'])); ?></td></tr>
                        <tr><td style="color:#777">Parent</td><td><?php echo e($user->parent?->username ?? 'Top level'); ?></td></tr>
                        <tr><td style="color:#777">Reference</td><td><?php echo e($user->reference ?? '—'); ?></td></tr>
                        <tr><td style="color:#777">Email</td><td><?php echo e($user->email); ?></td></tr>
                        <tr><td style="color:#777">Phone</td><td><?php echo e($user->phone ?: '—'); ?></td></tr>
                        <tr><td style="color:#777">Share</td><td><?php echo e(number_format($user->share_percent, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Company share</td><td><?php echo e(number_format($user->company_share_percent, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Match commission</td><td><?php echo e(number_format($user->commission_rate, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Session commission</td><td><?php echo e(number_format($user->session_commission_percent, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Casino commission</td><td><?php echo e(number_format($user->casino_commission_percent, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Matka commission</td><td><?php echo e(number_format($user->matka_commission_percent, 2)); ?>%</td></tr>
                        <tr><td style="color:#777">Secure code</td><td class="mono"><?php echo e($user->secure_code ?? '—'); ?></td></tr>
                        <tr><td style="color:#777">Joined</td><td><?php echo e($user->created_at->format('d M Y, h:i A')); ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="classic-card" style="margin-top:0">
            <div class="classic-card__head"><span>RECENT COIN LEDGER</span><a href="<?php echo e(route('admin.ledger.show', $level)); ?>">Open ledger →</a></div>
            <div class="table-wrap">
                <table class="data-table" style="min-width:0">
                    <thead><tr><th>Type</th><th>Amount</th><th>Balance</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $transactions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $transaction): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr>
                                <td><?php echo e($transaction->type_label); ?><span class="sub"><?php echo e($transaction->description); ?></span></td>
                                <td class="mono <?php echo e($transaction->amount >= 0 ? 'text-green' : 'text-red'); ?>"><?php echo e($transaction->amount >= 0 ? '+' : ''); ?><?php echo e(number_format($transaction->amount, 0)); ?></td>
                                <td class="mono"><?php echo e(number_format($transaction->balance_after, 0)); ?></td>
                                <td><span class="sub" style="margin:0"><?php echo e($transaction->created_at->format('d M, H:i')); ?></span></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="4"><div class="empty">No coin transactions.</div></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if($bets->isNotEmpty()): ?>
        <div class="classic-card">
            <div class="classic-card__head"><span>RECENT BETS</span></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Ticket</th><th>Match</th><th>Selection</th><th>Stake</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php $__currentLoopData = $bets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bet): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td><span class="ticket-code"><?php echo e($bet->bet_code); ?></span></td>
                                <td><?php echo e($bet->match_label); ?></td>
                                <td><?php echo e($bet->selection_name); ?> @ <?php echo e(odds($bet->odds)); ?></td>
                                <td class="mono"><?php echo e(number_format($bet->stake, 0)); ?></td>
                                <td><span class="badge badge--<?php echo e($bet->status_class); ?>"><?php echo e($bet->status_label); ?></span></td>
                                <td><span class="sub" style="margin:0"><?php echo e($bet->created_at->format('d M, H:i')); ?></span></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/admin/hierarchy/show.blade.php ENDPATH**/ ?>