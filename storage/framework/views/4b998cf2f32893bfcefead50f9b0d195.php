<?php $__env->startSection('title', 'Create account'); ?>

<?php $__env->startSection('content'); ?>
    <h2>Join <?php echo e($siteSettings['site_name']); ?></h2>
    <p>Open a free account in seconds. New players receive a <?php echo e(money($siteSettings['signup_bonus'])); ?> welcome bonus.</p>

    <div class="card">
        <?php echo $__env->make('partials.errors', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <form method="POST" action="<?php echo e(route('register')); ?>">
            <?php echo csrf_field(); ?>

            <div class="form-grid">
                <div class="field">
                    <label for="name">Full name</label>
                    <input class="input" id="name" name="name" type="text" value="<?php echo e(old('name')); ?>" placeholder="Your full name" required autofocus autocomplete="name">
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input" id="email" name="email" type="email" value="<?php echo e(old('email')); ?>" placeholder="you@example.com" required autocomplete="email">
                </div>
                <div class="field">
                    <label for="phone">Phone <span class="text-muted">(optional)</span></label>
                    <input class="input" id="phone" name="phone" type="text" value="<?php echo e(old('phone')); ?>" placeholder="+91 98765 43210" autocomplete="tel">
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input class="input" id="password" name="password" type="password" minlength="6" maxlength="6" pattern="(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]{6}" title="6 characters, letters and numbers only" placeholder="6 letters and numbers" required autocomplete="new-password">
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm password</label>
                    <input class="input" id="password_confirmation" name="password_confirmation" type="password" minlength="6" maxlength="6" placeholder="Repeat the 6 characters" required autocomplete="new-password">
                </div>
            </div>

            <div class="alert alert--info mt-8">A 10-character login ID (like CE23FS24SD) is created for you. Sign in with that ID or your email, plus your password.</div>

            <label class="check mt-8">
                <input type="checkbox" name="terms" value="1" <?php echo e(old('terms') ? 'checked' : ''); ?>>
                <span>I am 18+ and I agree to the betting rules, fair play policy and responsible gaming guidelines.</span>
            </label>

            <button class="btn btn--primary btn--block btn--lg mt-20" type="submit">Create my account</button>
        </form>

        <div class="auth-switch">Already have an account? <a href="<?php echo e(route('login')); ?>">Sign in</a></div>
    </div>

<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.auth', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Applications/XAMPP/xamppfiles/htdocs/joss_beting/resources/views/auth/register.blade.php ENDPATH**/ ?>