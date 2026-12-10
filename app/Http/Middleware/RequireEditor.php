<?php
namespace App\Http\Middleware;
use Closure;use Illuminate\Http\Request;use App\Billing\Entitlements;
class RequireEditor {public function handle(Request $request,Closure $next){abort_unless($request->user()&&in_array(app(\App\Editorial\Access::class)->role(),['owner','editor','contributor'],true),403);app(Entitlements::class)->require('cms');return $next($request);}}
