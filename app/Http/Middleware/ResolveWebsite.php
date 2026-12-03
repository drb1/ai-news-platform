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
  $start=microtime(true);
  $mapping=['google_client_id'=>'services.google.client_id','google_client_secret'=>'services.google.client_secret','facebook_client_id'=>'services.facebook.client_id','facebook_client_secret'=>'services.facebook.client_secret','recaptcha_site_key'=>'reader.captcha_site_key','recaptcha_secret_key'=>'reader.captcha_secret'];
  $previous=[];$secrets=$site->integration_secrets??[];
  foreach($mapping as $key=>$setting){$previous[$setting]=config($setting);if(!empty($secrets[$key]))config([$setting=>$secrets[$key]]);}
  foreach(['google','facebook'] as $provider){if(!empty($secrets[$provider.'_client_id'])){$key='services.'.$provider.'.redirect';$previous[$key]=config($key);config([$key=>$request->getSchemeAndHttpHost().'/reader/auth/'.$provider.'/callback']);}}
  try{
   $response=app(CurrentSite::class)->run($site,fn()=>$next($request));$ms=(int)((microtime(true)-$start)*1000);
   if($ms>2000||$response->getStatusCode()>=500)\Illuminate\Support\Facades\Log::warning('Publisher request monitor',['website_id'=>$site->id,'route'=>$request->route()?->getName(),'status'=>$response->getStatusCode(),'duration_ms'=>$ms]);
   return $response;
  }finally{config($previous);}
 }
}
