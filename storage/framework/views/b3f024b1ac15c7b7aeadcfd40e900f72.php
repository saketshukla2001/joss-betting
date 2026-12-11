<?php
    $copyPassword = trim((string) ($account->visible_password ?? ''));
    $copyDetails = implode("\n", [
        'Username: '.$account->username,
        'Password: '.$copyPassword,
        'Link: '.route('login'),
    ]);
?>
<div class="copy-login-actions <?php echo e(!empty($stacked) ? 'copy-login-actions--stack' : ''); ?>">
    <?php if($copyPassword !== ''): ?>
        <button type="button" data-copy="<?php echo e($copyDetails); ?>" data-copy-toast="Username, password and link copied" data-account-id="<?php echo e($account->id); ?>">COPY USERNAME, PASSWORD &amp; LINK</button>
    <?php else: ?>
        <button type="button" data-reset-password data-copy-after-save="1" data-username="<?php echo e($account->username); ?>" data-action="<?php echo e($resetUrl); ?>" data-account-id="<?php echo e($account->id); ?>">COPY USERNAME, PASSWORD &amp; LINK</button>
    <?php endif; ?>
</div>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/copy-login-actions.blade.php ENDPATH**/ ?>