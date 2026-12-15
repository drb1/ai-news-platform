@if(!request()->routeIs('platform.mfa.form','platform.mfa.verify') && !\App\Http\Middleware\VerifyRecaptcha::protectedStaffRoute(request()) && (app()->environment('production') || config('reader.captcha_enabled')) && config('reader.captcha_site_key') && config('reader.captcha_secret'))
    <meta name="recaptcha-site-key" content="{{ config('reader.captcha_site_key') }}">
    <script src="/js/form-captcha.js?v=2" defer></script>
@endif