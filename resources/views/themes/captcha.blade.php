@if(!\App\Http\Middleware\VerifyRecaptcha::authenticatedStaffRoute(request()) && (app()->environment('production') || config('reader.captcha_enabled')) && config('reader.captcha_site_key'))
    <meta name="recaptcha-site-key" content="{{ config('reader.captcha_site_key') }}">
    <script src="/js/form-captcha.js?v=1" defer></script>
@endif