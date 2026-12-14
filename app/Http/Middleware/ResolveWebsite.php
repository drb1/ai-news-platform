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
   $response->headers->set('Referrer-Policy','no-referrer');
   $response->headers->set('X-Content-Type-Options','nosniff');
   $response->headers->set('X-Frame-Options','DENY');
   $response->headers->set('Content-Security-Policy',"frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
   $response->headers->set('X-Robots-Tag','noindex, nofollow');
   return $response;
  }
  if($host===$platform && $request->isMethod('GET') && $request->path()==='/')return redirect('/platform-admin');
  abort_if($host===$platform,404);
  if($host===\App\Tenancy\PlatformDomains::publicHost()){
   if($request->is('apply'))return $next($request);
   abort_unless($request->isMethodSafe(),404);
   if($request->path()==='/'){
    $products=config('remote.mode')?collect():\Illuminate\Support\Facades\DB::table('commercial_products')->where('active',true)->orderBy('kind')->orderBy('name')->limit(24)->get(['name','kind','description','amount_pence','interval']);
    $response=response()->view('platform.landing',['products'=>$products,'planGroups'=>\App\Commercial\PublicPlanCatalogue::groups()]);
    if(config('lnn.deployment_role')!=='production')$response->headers->set('X-Robots-Tag','noindex, nofollow');
    return $response;
   }
   if($request->is('robots.txt'))return response("User-agent: *\nDisallow: /platform-admin/\n",200,['Content-Type'=>'text/plain; charset=UTF-8']);
   abort(404);
  }
  $site=Website::where('domain',$host)->whereNull('remote_server_id')->where('active',true)->first();
  if(config('custom-domains.enabled')&&!config('remote.mode')){
   $connection=\App\Models\CustomDomainConnection::forHost($host)->first();
   if($connection){
    $target=$connection->website;
    abort_unless($target&&$target->active&&!$target->remote_server_id&&(!$site||$site->id===$target->id),404);
    $external=$host===$connection->hostname||$host===$connection->www_host;
    if($external&&in_array($connection->status,['waiting_tls','active'],true)&&$request->isMethod('GET')&&$request->path()==='.well-known/news-platform-domain/'.$connection->token){
     return response('news-platform-domain:'.$connection->id.':'.$connection->token,200,['Content-Type'=>'text/plain; charset=UTF-8','Cache-Control'=>'no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
    if($connection->status==='active'){
     abort_unless($target->domain===$connection->hostname,404);
     if($host!==$connection->hostname){
      abort_unless($request->isMethodSafe(),409,'Use the canonical publisher domain.');
      return redirect()->away('https://'.$connection->hostname.$request->getRequestUri(),301,['Cache-Control'=>'no-store']);
     }
     $site=$target;
    }elseif($external){
     abort(503,'Custom domain setup is in progress. Please use the existing website.');
    }
   }
  }
  abort_unless($site,404);
  $start=microtime(true);
  $mapping=['google_client_id'=>'services.google.client_id','google_client_secret'=>'services.google.client_secret','facebook_client_id'=>'services.facebook.client_id','facebook_client_secret'=>'services.facebook.client_secret','recaptcha_site_key'=>'reader.captcha_site_key','recaptcha_secret_key'=>'reader.captcha_secret'];
  $previous=[];$secrets=$site->integration_secrets??[];
  // OAuth credentials belong only to this publisher. Shared CAPTCHA credentials
  // are allowed for platform-managed hosts and local/test fixtures.
  foreach($mapping as $key=>$setting){
   $previous[$setting]=config($setting);
   $captcha=str_starts_with($key,'recaptcha');
   $hasCaptchaOverride=array_key_exists('recaptcha_site_key',$secrets)||array_key_exists('recaptcha_secret_key',$secrets);
   config([$setting=>$captcha&&!$hasCaptchaOverride&&(\App\Tenancy\PlatformDomains::managed($host)||app()->environment('local','testing'))?$previous[$setting]:($secrets[$key]??null)]);
  }
  foreach(['google','facebook'] as $provider){
   $key='services.'.$provider.'.redirect';$previous[$key]=config($key);
   $scheme=app()->environment('production')||config('lnn.force_https')?'https':$request->getScheme();
   $origin=$scheme.'://'.$request->getHttpHost();
   config([$key=>$secrets[$provider.'_callback']??($origin.'/reader/auth/'.$provider.'/callback')]);
  }
  // Opt-in aggregate diagnostics only; no SQL, bindings, cookies or reader IDs
  // are emitted. Only explicitly enabled public GET page routes are profiled.
  $profile=config('lnn.homepage_profile',false)&&$request->isMethod('GET')&&$request->routeIs('home','home.en');
  $pageProfile=config('lnn.public_page_profile',false)&&$request->isMethod('GET')&&$request->routeIs('article','article.en','legacy','legacy.en','legacy.ne','category','category.en');
  $connection=($profile||$pageProfile)?\Illuminate\Support\Facades\DB::connection():null;
  $ownQueryLog=$connection&&!$connection->logging();
  $queryOffset=$connection?count($connection->getQueryLog()):0;
  if($ownQueryLog)$connection->enableQueryLog();
  try{
   $response=app(CurrentSite::class)->run($site,fn()=>$next($request));$ms=(int)((microtime(true)-$start)*1000);
   if($connection){
    $queries=array_slice($connection->getQueryLog(),$queryOffset);
    $dbMs=round(array_sum(array_column($queries,'time')),2);
    \Illuminate\Support\Facades\Log::info($profile?'Homepage performance profile':'Public page performance profile',['website_id'=>$site->id,'route'=>$request->route()->getName(),'status'=>$response->getStatusCode(),'duration_ms'=>$ms,'db_queries'=>count($queries),'db_ms'=>$dbMs,'other_ms_estimate'=>max(0,round($ms-$dbMs,2))]);
   }
   if($ms>2000||$response->getStatusCode()>=500)\Illuminate\Support\Facades\Log::warning('Publisher request monitor',['website_id'=>$site->id,'route'=>$request->route()?->getName(),'status'=>$response->getStatusCode(),'duration_ms'=>$ms]);
   if(config('lnn.deployment_role')!=='production')$response->headers->set('X-Robots-Tag','noindex, nofollow');
   return $response;
  }finally{if($ownQueryLog){$connection->disableQueryLog();$connection->flushQueryLog();}config($previous);}
 }
}
