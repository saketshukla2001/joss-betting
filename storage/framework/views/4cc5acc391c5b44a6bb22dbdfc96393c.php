<?php
    $client = auth()->user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="theme-color" content="<?php echo e($siteSettings['panel_primary'] ?? '#1e6b1e'); ?>">
    <title><?php echo $__env->yieldContent('title', 'Client'); ?> · <?php echo e($siteSettings['site_name']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo e(asset('img/brand/favicon.png')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>?v=20261211">
    <link rel="stylesheet" href="<?php echo e(asset('css/admin-classic.css')); ?>?v=20261211">
    <?php
        $theme = function (string $key, string $fallback) use ($siteSettings) {
            $value = $siteSettings[$key] ?? '';
            return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
        };
    ?>
    <style>
        :root {
            --panel-primary: <?php echo e($theme('panel_primary', '#1e6b1e')); ?>;
            --panel-primary-dark: <?php echo e($theme('panel_primary_dark', '#155315')); ?>;
            --panel-primary-mid: <?php echo e($theme('panel_primary_mid', '#2a7a2a')); ?>;
            --panel-accent: <?php echo e($theme('panel_accent', '#ffb74d')); ?>;
            --panel-soft: <?php echo e($theme('panel_soft', '#eef5ee')); ?>;
        }
    </style>
    <?php echo $__env->yieldPushContent('head'); ?>
</head>
<body class="admin-body admin-classic">
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <div class="admin-sidebar__brand">
            <a class="brand" href="<?php echo e(route('dashboard')); ?>">
                <img class="brand__logo" src="<?php echo e(asset('img/brand/joshexch.png')); ?>" alt="<?php echo e($siteSettings['site_name']); ?>" width="40" height="40">
                <span class="brand__text">Josh<span>exch</span></span>
            </a>
            <button class="icon-btn admin-sidebar__close" id="admin-sidebar-close" type="button" aria-label="Close menu">×</button>
        </div>

        <div style="padding:8px 16px 12px;border-bottom:1px solid rgba(255,255,255,.12)">
            <span class="badge badge--success">Client</span>
            <span style="display:block;color:#cfe3cf;font-size:.68rem;margin-top:5px"><?php echo e($client->username); ?> · <?php echo e(number_format($client->balance, 2)); ?> coins</span>
        </div>

        <nav class="admin-nav">
            <a class="admin-nav__link <?php echo e(request()->routeIs('dashboard') ? 'active' : ''); ?>" href="<?php echo e(route('dashboard')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="11" width="8" height="10" rx="1"/><rect x="3" y="14" width="8" height="7" rx="1"/></svg>
                Dashboard
            </a>
            <a class="admin-nav__link <?php echo e(request()->routeIs('sports.*') ? 'active' : ''); ?>" href="<?php echo e(route('sports.index')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 3a15 15 0 010 18M3 12h18"/></svg>
                Sports
            </a>
            <a class="admin-nav__link <?php echo e(request()->routeIs('cricket.*') ? 'active' : ''); ?>" href="<?php echo e(route('cricket.index')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M8 14c1.5 2 6.5 2 8 0"/></svg>
                Cricket
            </a>
            <a class="admin-nav__link <?php echo e(request()->routeIs('bets.*') ? 'active' : ''); ?>" href="<?php echo e(route('bets.index')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                My Bets
            </a>
            <a class="admin-nav__link <?php echo e(request()->routeIs('wallet.*') ? 'active' : ''); ?>" href="<?php echo e(route('wallet.index')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h18v12H3z"/><path d="M3 7l3-3h12l3 3"/><circle cx="16.5" cy="13" r="1.3" fill="currentColor" stroke="none"/></svg>
                Wallet
            </a>
            <a class="admin-nav__link <?php echo e(request()->routeIs('account.*') ? 'active' : ''); ?>" href="<?php echo e(route('account.index')); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a7 7 0 0114 0v1"/></svg>
                My Profile
            </a>
        </nav>
    </aside>

    <div class="admin-overlay" id="admin-overlay"></div>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="icon-btn admin-sidebar-toggle" id="admin-sidebar-toggle" type="button" aria-label="Open menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
            <div class="admin-topbar__title">
                <?php echo $__env->yieldContent('page-title', 'Client'); ?>
                <span><?php echo $__env->yieldContent('page-subtitle', $client->username); ?></span>
            </div>
            <div class="admin-topbar__spacer"></div>
            <a class="badge badge--success" href="<?php echo e(route('wallet.index')); ?>" data-balance><?php echo e(number_format($client->balance, 2)); ?></a>
            <div class="user-menu" data-user-menu>
                <button class="user-menu__trigger" type="button" data-user-menu-trigger>
                    <span><?php echo e($client->name); ?></span>
                    <span class="chev">▾</span>
                </button>
                <div class="user-menu__panel">
                    <div class="user-menu__head">
                        <strong><?php echo e($client->name); ?></strong>
                        <span>Client · <?php echo e($client->username); ?></span>
                    </div>
                    <a href="<?php echo e(route('account.index')); ?>">My Profile</a>
                    <form method="POST" action="<?php echo e(route('logout')); ?>">
                        <?php echo csrf_field(); ?>
                        <button type="submit">Logout</button>
                    </form>
                </div>
            </div>
        </header>

        <div class="admin-content">
            <?php if(session('success')): ?>
                <div class="alert alert--success"><?php echo e(session('success')); ?></div>
            <?php endif; ?>
            <?php if(session('error')): ?>
                <div class="alert alert--error"><?php echo e(session('error')); ?></div>
            <?php endif; ?>
            <?php if($errors->any()): ?>
                <div class="alert alert--error">
                    <strong>Please fix:</strong>
                    <ul>
                        <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($error); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php echo $__env->yieldContent('content'); ?>
        </div>
    </div>
</div>

<aside id="bet-slip" class="bet-slip" aria-hidden="true" aria-label="Bet slip">
    <div class="bet-slip__head">
        <strong>Bet Slip</strong>
        <button class="slip-close" type="button" data-slip-close aria-label="Close bet slip">×</button>
    </div>
    <div class="bet-slip__body">
        <div id="slip-empty" class="empty">
            <strong>Your slip is empty</strong>
            <p>Tap any odds to add a selection.</p>
        </div>
        <div id="slip-body" hidden>
            <div class="slip-selection">
                <div class="slip-selection__match" id="slip-match"></div>
                <div class="slip-selection__name" id="slip-selection-name"></div>
                <div class="slip-selection__market" id="slip-market-name"></div>
                <div class="slip-selection__row">
                    <span>Odds</span>
                    <strong class="slip-selection__odds" id="slip-odds">0.00</strong>
                </div>
            </div>
            <div class="slip-stake">
                <div class="slip-stake__label">
                    <span>Stake</span>
                    <span>Min <?php echo e(money($siteSettings['min_stake'], false)); ?> · Max <?php echo e(money($siteSettings['max_stake'], false)); ?></span>
                </div>
                <input class="input" type="number" id="slip-stake" min="<?php echo e($siteSettings['min_stake']); ?>" max="<?php echo e($siteSettings['max_stake']); ?>" step="1" inputmode="numeric" value="<?php echo e($siteSettings['min_stake']); ?>">
            </div>
            <div class="slip-error" id="slip-error" role="alert"></div>
            <div class="slip-return">
                <span>Potential return</span>
                <strong id="slip-return">₹0.00</strong>
            </div>
            <button class="btn btn--primary btn--block" type="button" id="slip-place">Place bet</button>
        </div>
    </div>
</aside>
<div class="slip-overlay" id="slip-overlay"></div>
<button class="slip-fab hidden" id="slip-fab" type="button" aria-label="Open bet slip">Bet Slip <span class="count" data-slip-count>0</span></button>

<div class="toast-stack" id="toast-stack"></div>
<script>
window.BETZONE = {
    authenticated: true,
    canBet: true,
    isAdmin: false,
    isAgent: false,
    csrf: <?php echo json_encode(csrf_token(), 15, 512) ?>,
    betUrl: <?php echo json_encode(route('bets.store'), 15, 512) ?>,
    loginUrl: <?php echo json_encode(route('login'), 15, 512) ?>,
    oddsUrl: <?php echo json_encode(route('api.odds'), 15, 512) ?>,
    currency: <?php echo json_encode($siteSettings['currency'], 15, 512) ?>,
    balance: <?php echo json_encode((float) $client->balance, 15, 512) ?>,
    minStake: <?php echo json_encode((float) $siteSettings['min_stake'], 15, 512) ?>,
    maxStake: <?php echo json_encode((float) $siteSettings['max_stake'], 15, 512) ?>
};
</script>
<script src="<?php echo e(asset('js/app.js')); ?>?v=20261211" defer></script>
<?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/layouts/client.blade.php ENDPATH**/ ?>