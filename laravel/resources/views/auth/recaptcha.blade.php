@if ($addition !== null)
    <div class="sign-in-captcha sign-in-addition">
        <label>What is <span data-login-addition>{{ $addition }}</span>?
            <input name="addition_answer" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" autocomplete="off" required>
        </label>
        <button type="button" class="btn btn-outline-dark" data-refresh-addition>Refresh question</button>
    </div>
@elseif ($captchaConfigured)
    <div class="sign-in-captcha" data-admin-recaptcha data-sitekey="{{ $siteKey }}"></div>
@endif