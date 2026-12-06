@php
    $copyLogin = route('login');
    $copyPassword = (string) ($account->visible_password ?? '');
    $copyEmail = (string) ($account->email ?? '');
    $copyAll = implode("\n", [
        'Login link: '.$copyLogin,
        'Username: '.$account->username,
        'Password: '.($copyPassword !== '' ? $copyPassword : 'Not set'),
        'Email: '.($copyEmail !== '' ? $copyEmail : 'Not set'),
    ]);
@endphp
<div class="copy-login-actions {{ !empty($stacked) ? 'copy-login-actions--stack' : '' }}">
    <button type="button" data-copy="{{ $copyLogin }}">COPY LOGIN LINK</button>
    <button type="button" data-copy="{{ $copyPassword }}" data-copy-empty="Reset the password first, then copy it.">COPY PASSWORD</button>
    <button type="button" data-copy="{{ $copyEmail }}" data-copy-empty="No email on this account.">COPY EMAIL</button>
    <button type="button" data-copy="{{ $copyAll }}">COPY ALL</button>
</div>
