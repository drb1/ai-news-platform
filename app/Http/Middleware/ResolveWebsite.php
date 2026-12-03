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
  if($host===$platform && $request->isMethod('GET') && $request->path()==='/')return redirect('/platform-admin');
  abort_if($host===$platform,404);
  if($host===\App\Tenancy\PlatformDomains::publicHost()){
   abort_unless($request->isMethodSafe(),404);
   if($request->path()==='/')return response()->view('platform.landing');
   if($request->is('robots.txt'))return response("User-agent: *\nDisallow: /platform-admin/\n",200,['Content-Type'=>'text/plain; charset=UTF-8']);
   abort(404);
  }
  $site=Website::where('domain',$host)->where('active',true)->firstOrFail();
  $start=microtime(true);
  $mapping=['google_client_id'=>'services.google.client_id','google_client_secret'=>'services.google.client_secret','facebook_client_id'=>'services.facebook.client_id','facebook_client_secret'=>'services.facebook.client_secret','recaptcha_site_key'=>'reader.captcha_site_key','recaptcha_secret_key'=>'reader.captcha_secret'];
  $previous=[];$secrets=$site->integration_secrets??[];
  // OAuth configuration must be complete per provider; never mix a publisher's
  // client ID with another publisher's secret. Environment credentials are founder-only.
  $founder=$site->organisation->slug==='london-nepal-news';
  foreach($mapping as $key=>$setting){$previous[$setting]=config($setting);$group=str_starts_with($key,'recaptcha')?'recaptcha':explode('_',$key)[0];$hasOverride=collect(array_keys($secrets))->contains(fn($k)=>str_starts_with($k,$group.'_')&&!str_ends_with($k,'_callback'));config([$setting=>$hasOverride?($secrets[$key]??null):(($founder||($group==='recaptcha'&&\App\Tenancy\PlatformDomains::managed($host)))?$previous[$setting]:null)]);}
  foreach(['google','facebook'] as $provider){$key='services.'.$provider.'.redirect';$previous[$key]=config($key);$override=collect(array_keys($secrets))->contains(fn($k)=>str_starts_with($k,$provider.'_')&&!str_ends_with($k,'_callback'));config([$key=>$secrets[$provider.'_callback']??($override?$request->getSchemeAndHttpHost().'/reader/auth/'.$provider.'/callback':($founder?$previous[$key]:null))]);}
  try{
   $response=app(CurrentSite::class)->run($site,fn()=>$next($request));$ms=(int)((microtime(true)-$start)*1000);
   if($ms>2000||$response->getStatusCode()>=500)\Illuminate\Support\Facades\Log::warning('Publisher request monitor',['website_id'=>$site->id,'route'=>$request->route()?->getName(),'status'=>$response->getStatusCode(),'duration_ms'=>$ms]);
   return $response;
  }finally{config($previous);}
 }
}
