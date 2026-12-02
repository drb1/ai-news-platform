<?php
namespace App\Http\Middleware;
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Closure;
use Illuminate\Http\Request;
class ResolveWebsite {
 public function handle(Request $request, Closure $next) {
  $host=strtolower($request->getHost());
  $platform=strtolower((string)config('lnn.platform_host','localhost'));
  if ($request->is('platform-admin','platform-admin/*')) {
   abort_unless($host===$platform,404);
   $response=$next($request);
   $response->headers->set('Cache-Control','private, no-store');
   return $response;
  }
  abort_if($host===$platform,404);
  $site=Website::where('domain',$host)->where('active',true)->firstOrFail();
  return app(CurrentSite::class)->run($site,fn()=>$next($request));
 }
}
