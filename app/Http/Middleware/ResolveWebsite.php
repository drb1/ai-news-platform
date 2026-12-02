<?php
namespace App\Http\Middleware;
use App\Models\Website;use App\Tenancy\CurrentSite;use Closure;use Illuminate\Http\Request;
class ResolveWebsite {public function handle(Request $request,Closure $next){$context=app(CurrentSite::class);$site=Website::where('domain',strtolower($request->getHost()))->where('active',true)->firstOrFail();return $context->run($site,fn()=>$next($request));}}
