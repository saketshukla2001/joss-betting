<?php
    $copyLogin = route('login');
    $copyPassword = (string) ($account->visible_password ?? '');
    $copyEmail = (string) ($account->email ?? '');
    $copyAll = implode("\n", [
        'Login link: '.$copyLogin,
        'Username: '.$account->username,
        'Password: '.($copyPassword !== '' ? $copyPassword : 'Not set'),
        'Email: '.($copyEmail !== '' ? $copyEmail : 'Not set'),
    ]);
?>
<div class="copy-login-actions <?php echo e(!empty($stacked) ? 'copy-login-actions--stack' : ''); ?>">
    <button type="button" data-copy="<?php echo e($copyLogin); ?>">COPY LOGIN LINK</button>
    <button type="button" data-copy="<?php echo e($copyPassword); ?>" data-copy-empty="Reset the password first, then copy it.">COPY PASSWORD</button>
    <button type="button" data-copy="<?php echo e($copyEmail); ?>" data-copy-empty="No email on this account.">COPY EMAIL</button>
    <button type="button" data-copy="<?php echo e($copyAll); ?>">COPY ALL</button>
</div>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/copy-login-actions.blade.php ENDPATH**/ ?>