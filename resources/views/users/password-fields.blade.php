<div class="mb-3">
    <label class="form-label" for="{{ $passwordPrefix }}-password">New password</label>
    <input id="{{ $passwordPrefix }}-password" type="password" name="password" class="form-control" autocomplete="new-password" minlength="12" required aria-describedby="{{ $passwordPrefix }}-password-help">
    <div class="form-text" id="{{ $passwordPrefix }}-password-help">Use at least 12 characters and at most 72 bytes.</div>
</div>
<div class="mb-3">
    <label class="form-label" for="{{ $passwordPrefix }}-confirmation">Confirm password</label>
    <input id="{{ $passwordPrefix }}-confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
</div>
