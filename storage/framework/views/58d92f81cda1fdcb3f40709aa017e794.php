<dialog class="hierarchy-modal" id="password-reset-dialog">
    <form method="POST" id="password-reset-form">
        <?php echo csrf_field(); ?>
        <h3>Reset password</h3>
        <p class="hint" id="password-reset-label"></p>
        <div class="field">
            <label for="reset-password-input">New password</label>
            <input class="input" id="reset-password-input" name="password" type="text" minlength="6" maxlength="6" pattern="(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]{6}" title="6 characters, letters and numbers only" required autocomplete="off">
        </div>
        <p class="hint">6 characters, letters and numbers only. It stays visible in the password column.</p>
        <p class="hint" id="password-reset-error" hidden style="color:#c0392b"></p>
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
    var error = document.getElementById('password-reset-error');
    var opener = null;
    if (!dialog || !form || !input) return;

    function generatedPassword() {
        var letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        var digits = '23456789';
        var pool = letters + digits;
        var chars = [
            letters.charAt(Math.floor(Math.random() * letters.length)),
            letters.charAt(Math.floor(Math.random() * letters.length)),
            digits.charAt(Math.floor(Math.random() * digits.length)),
            digits.charAt(Math.floor(Math.random() * digits.length))
        ];
        while (chars.length < 6) chars.push(pool.charAt(Math.floor(Math.random() * pool.length)));
        for (var i = chars.length - 1; i > 0; i--) {
            var swap = Math.floor(Math.random() * (i + 1));
            var hold = chars[i];
            chars[i] = chars[swap];
            chars[swap] = hold;
        }
        return chars.join('');
    }

    function showError(message) {
        if (!error) return;
        error.hidden = !message;
        error.textContent = message || '';
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-reset-password]');
        if (!button) return;
        event.preventDefault();
        opener = button;
        form.action = button.getAttribute('data-action');
        form.dataset.copyAfter = button.hasAttribute('data-copy-after-save') ? '1' : '';
        var username = button.getAttribute('data-username') || 'this account';
        label.textContent = form.dataset.copyAfter === '1'
            ? 'Set a password for ' + username + '. After you save, the username, password and login link are copied.'
            : 'Set the login password for ' + username + '.';
        input.value = generatedPassword();
        showError('');
        document.querySelectorAll('.row-popup').forEach(function (popup) { popup.classList.remove('open'); });
        if (typeof dialog.showModal === 'function') dialog.showModal();
        input.focus();
        input.select();
    });

    form.addEventListener('submit', function (event) {
        if (form.dataset.copyAfter !== '1') return;
        event.preventDefault();
        showError('');
        var submit = form.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    var message = data.errors && data.errors.password ? data.errors.password[0] : (data.message || 'Could not save the password.');
                    throw new Error(message);
                }
                return data;
            });
        }).then(function (data) {
            var text = 'Username: ' + data.username + '\nPassword: ' + data.password + '\nLink: ' + data.link;
            var finish = function (copied) {
                if (window.betzoneToast) {
                    window.betzoneToast(copied ? 'Username, password and link copied' : 'Password saved. Copy it again from the menu.', copied ? 'success' : 'error');
                }
                if (opener) {
                    opener.removeAttribute('data-reset-password');
                    opener.removeAttribute('data-copy-after-save');
                    opener.removeAttribute('data-action');
                    opener.setAttribute('data-copy', text);
                    opener.setAttribute('data-copy-toast', 'Username, password and link copied');
                    var cell = document.querySelector('[data-visible-password="' + opener.getAttribute('data-account-id') + '"]');
                    if (cell) cell.textContent = data.password;
                }
                dialog.close();
            };
            var copy = window.betzoneCopy ? window.betzoneCopy(text) : Promise.resolve();
            return copy.then(function () { finish(true); }).catch(function () { finish(false); });
        }).catch(function (reason) {
            showError(reason && reason.message ? reason.message : 'Could not save the password.');
        }).finally(function () {
            if (submit) submit.disabled = false;
        });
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