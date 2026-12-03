<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void { $proxies=array_values(array_filter(array_map('trim',explode(',',(string)env('TRUSTED_PROXIES',''))))); if($proxies!==[])$middleware->trustProxies(at:$proxies); $middleware->validateCsrfTokens(except:['platform-admin/stripe/webhook']); $middleware->web(prepend: [\App\Http\Middleware\ResolveWebsite::class]); $middleware->web(append: [\App\Http\Middleware\VerifyRecaptcha::class]); $middleware->alias(['editor' => \App\Http\Middleware\RequireEditor::class]); $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\RequirePlatformAdmin::class); })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();
