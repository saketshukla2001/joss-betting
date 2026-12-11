@php
    $copyPassword = trim((string) ($account->visible_password ?? ''));
    $copyDetails = implode("\n", [
        'Username: '.$account->username,
        'Password: '.$copyPassword,
        'Link: '.route('login'),
    ]);
@endphp
<div class="copy-login-actions {{ !empty($stacked) ? 'copy-login-actions--stack' : '' }}">
    @if($copyPassword !== '')
        <button type="button" data-copy="{{ $copyDetails }}" data-copy-toast="Username, password and link copied" data-account-id="{{ $account->id }}">COPY USERNAME, PASSWORD &amp; LINK</button>
    @else
        <button type="button" data-reset-password data-copy-after-save="1" data-username="{{ $account->username }}" data-action="{{ $resetUrl }}" data-account-id="{{ $account->id }}">COPY USERNAME, PASSWORD &amp; LINK</button>
    @endif
</div>
