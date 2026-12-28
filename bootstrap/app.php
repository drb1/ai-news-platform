<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void { $middleware->redirectUsersTo(fn()=>route('admin.index')); $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustDeploymentProxy::class); $middleware->append(\App\Http\Middleware\CentralMediaHost::class); $middleware->validateCsrfTokens(except:['platform-admin/stripe/webhook','platform-admin/hosting-payment/webhook','migration/wordpress/receive','platform-admin/remote-heartbeat','platform-admin/remote-ai']); $middleware->web(prepend: [\App\Http\Middleware\PublicImageCdn::class, \App\Http\Middleware\AdminRequestProfile::class, \App\Http\Middleware\ResolveWebsite::class]); $middleware->web(append: [\App\Http\Middleware\EnforcePublisherAccount::class, \App\Http\Middleware\VerifyRecaptcha::class]); $middleware->alias(['editor' => \App\Http\Middleware\RequireEditor::class]); $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\RequirePlatformAdmin::class); })
    ->withExceptions(function (Exceptions $exceptions): void { $exceptions->dontFlash(['code','token','_recaptcha','cdn_api_token','access_key','secret_key','current_password','password','password_confirmation','api_key','client_secret','google_client_secret','facebook_client_secret','recaptcha_secret_key']); })
    ->create();
