<?php
    $siteName = $siteSettings['site_name'] ?? 'Joshexch';
    $year = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="theme-color" content="#fbfcfe">
    <title><?php echo $__env->yieldContent('title', 'Sign in'); ?> · <?php echo e($siteName); ?></title>
    <link rel="icon" type="image/png" href="<?php echo e(asset('img/brand/favicon.png')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/auth.css')); ?>?v=20261211d">
</head>
<body class="auth-body">
<div class="auth-shell">
    <div class="auth-wrap">
        <div class="auth-brand">
            <span class="auth-brand__halo" aria-hidden="true"></span>
            <img class="auth-brand__logo" src="<?php echo e(asset('img/brand/joshexch.png')); ?>" alt="<?php echo e($siteName); ?>" width="108" height="108">
        </div>

        <main class="auth-card">
            <?php echo $__env->yieldContent('content'); ?>
        </main>

        <p class="auth-legal">© <?php echo e($year); ?> <?php echo e($siteName); ?> · 18+ Play responsibly</p>
    </div>
</div>

<div class="toast-stack" id="toast-stack">
    <?php if(session('success')): ?>
        <div class="toast toast--success" data-flash-toast>
            <span class="toast__ico">✓</span><span><?php echo e(session('success')); ?></span>
            <button type="button" aria-label="Dismiss">×</button>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-fill-username]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            // The demo buttons live outside <form>, so scope the lookup to the card.
            var scope = btn.closest('.auth-card') || document;
            var user = scope.querySelector('[name="username"]');
            var pass = scope.querySelector('[name="password"]');
            if (user) { user.value = btn.getAttribute('data-fill-username') || ''; user.focus(); }
            if (pass) { pass.value = btn.getAttribute('data-fill-password') || ''; }
            showToast('Demo credentials filled');
        });
    });

    function showToast(message) {
        var stack = document.getElementById('toast-stack');
        if (!stack) return;
        var toast = document.createElement('div');
        toast.className = 'toast toast--success';
        toast.innerHTML = '<span class="toast__ico">\u2713</span><span></span><button type="button" aria-label="Dismiss">\u00d7</button>';
        toast.querySelectorAll('span')[1].textContent = message;
        toast.querySelector('button').addEventListener('click', function () { toast.remove(); });
        stack.appendChild(toast);
        setTimeout(function () { toast.remove(); }, 3000);
    }

    document.querySelectorAll('[data-flash-toast] button').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var toast = btn.closest('[data-flash-toast]');
            if (toast) toast.remove();
        });
    });
});
</script>
<?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/layouts/auth.blade.php ENDPATH**/ ?>