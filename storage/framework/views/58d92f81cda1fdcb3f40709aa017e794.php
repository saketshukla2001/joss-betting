<dialog class="hierarchy-modal" id="password-reset-dialog">
    <form method="POST" id="password-reset-form">
        <?php echo csrf_field(); ?>
        <h3>Reset password</h3>
        <p class="hint" id="password-reset-label"></p>
        <div class="field">
            <label for="reset-password-input">New password</label>
            <input class="input" id="reset-password-input" name="password" type="text" minlength="5" maxlength="32" required autocomplete="off">
        </div>
        <p class="hint">This becomes the login password. It stays visible in the password column.</p>
        <div class="form-actions" style="display:flex;gap:8px;margin-top:12px">
            <button class="btn btn--primary btn--sm" type="submit">Save password</button>
            <button class="btn btn--ghost btn--sm" type="button" id="password-reset-generate">Generate</button>
            <button class="btn btn--ghost btn--sm" type="button" data-close-password>Cancel</button>
        </div>
    </form>
</dialog>

<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    var dialog = document.getElementById('password-reset-dialog');
    var form = document.getElementById('password-reset-form');
    var input = document.getElementById('reset-password-input');
    var label = document.getElementById('password-reset-label');
    if (!dialog || !form || !input) return;

    function generatedPassword() {
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        var out = '';
        for (var i = 0; i < 6; i++) out += chars[Math.floor(Math.random() * chars.length)];
        return out;
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-reset-password]');
        if (!button) return;
        event.preventDefault();
        form.action = button.getAttribute('data-action');
        label.textContent = 'Set the login password for ' + (button.getAttribute('data-username') || 'this account') + '.';
        input.value = generatedPassword();
        document.querySelectorAll('.row-popup').forEach(function (popup) { popup.classList.remove('open'); });
        if (typeof dialog.showModal === 'function') dialog.showModal();
        input.focus();
        input.select();
    });

    var generate = document.getElementById('password-reset-generate');
    if (generate) {
        generate.addEventListener('click', function () {
            input.value = generatedPassword();
            input.focus();
            input.select();
        });
    }

    dialog.querySelectorAll('[data-close-password]').forEach(function (button) {
        button.addEventListener('click', function () { dialog.close(); });
    });
})();
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/partials/password-reset-dialog.blade.php ENDPATH**/ ?>