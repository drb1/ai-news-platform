<?php
namespace App\Http\Middleware;

use App\Editorial\{CentralMedia,NewsImage,PublisherCdn};
use App\Models\{Article,MediaAsset,Website};
use App\Tenancy\CurrentSite;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Log,Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CentralMediaHost{
 public function handle(Request $r,Closure $next){
  $host=strtolower($r->getHost());
  $shared=CentralMedia::host()!==''&&$host===CentralMedia::host();
  // Pending host verification is a single public nonce response, never a web session.
  if(!$shared&&in_array($r->method(),['GET','HEAD'],true)&&$r->query->count()===0
   &&preg_match('~^/cdn-verification/([a-f0-9]{48})$~D',$r->getPathInfo(),$proof)
   &&PublisherCdn::pendingProof($host,$proof[1])){
   return response('news-platform-cdn='.$proof[1],200,['Cache-Control'=>'private, no-store','Content-Type'=>'text/plain; charset=UTF-8','X-Content-Type-Options'=>'nosniff','X-Robots-Tag'=>'noindex, nofollow'])->prepare($r);
  }
  $custom=$shared?null:PublisherCdn::resolve($host);
  if(!$shared&&!$custom)return $next($r);
  // No web session, authentication, redirect or publisher HTML on this host.
  $error=fn(int $status)=>response('Media unavailable.', $status,['Cache-Control'=>'private, no-store','Content-Type'=>'text/plain; charset=UTF-8','X-Content-Type-Options'=>'nosniff'])->prepare($r);
  if(!in_array($r->method(),['GET','HEAD'],true))return $error(405);
  if($r->getPathInfo()==='/robots.txt'){
   $robots=config('lnn.deployment_role')==='production'&&(!$custom||$custom->search_indexing)?"User-agent: *\nDisallow: /\nAllow: /media/\n":"User-agent: *\nDisallow: /\n";
   return response($robots,200,['Content-Type'=>'text/plain; charset=UTF-8','Cache-Control'=>'private, no-store'])->prepare($r);
  }
  if(preg_match('~^/media/([1-9][0-9]{0,17})/advertisements/([1-9][0-9]{0,17})/image$~D',$r->getPathInfo(),$commercial)){
   $query=$r->query->all();
   if(array_diff(array_keys($query),['w'])||(isset($query['w'])&&(!is_string($query['w'])||!in_array($query['w'],array_map('strval',\App\Editorial\AdImageDelivery::WIDTHS),true))))return $error(404);
   if($r->headers->has('Range'))return $error(416);
   try{
    $site=Website::whereKey((int)$commercial[1])->where('active',true)->whereNull('remote_server_id')->first();
    if(!$site||($custom?(int)$custom->id!==(int)$site->id:!CentralMedia::enabled($site))||($site->publisher_profile['commercial_cdn_enabled']??false)!==true)return $error(404);
    return app(CurrentSite::class)->run($site,function()use($r,$query,$commercial,$error){
     $ad=\App\Models\Advertisement::visible()->with('media')->find((int)$commercial[2]);
     $slots=app(\App\Editorial\PublicAdvertisements::class)->enabledSlots(app(\App\Themes\Design::class)->current());
     if(!$ad||!array_intersect($ad->placementKeys(),$slots))return $error(404);
     $response=\App\Editorial\CommercialMedia::response($ad,$query['w']??null,true);
     $response->headers->set('X-Robots-Tag','noindex, nofollow');
     return $response->prepare($r);
    });
   }catch(HttpExceptionInterface $e){return $error($e->getStatusCode());}
   catch(\Throwable $e){Log::warning('Commercial CDN unavailable',['website_id'=>(int)$commercial[1],'exception'=>$e::class]);return $error(503);}
  }
  if(!preg_match('~^/media/([1-9][0-9]{0,17})/([1-9][0-9]{0,17})/(ne|en)/(featured|inline/([1-9][0-9]{0,17}))\\.webp$~D',$r->getPathInfo(),$m))return $error(404);
  $query=$r->query->all();
  if(array_diff(array_keys($query),['w','v'])||(array_key_exists('v',$query)&&(!is_string($query['v'])||!preg_match('/^[a-f0-9]{24}$/D',$query['v'])))||(array_key_exists('w',$query)&&(!config('lnn.responsive_news_images',false)||!is_string($query['w'])||!in_array($query['w'],array_map('strval',NewsImage::WIDTHS),true))))return $error(404);
  // Reject partial requests rather than allowing a range response into an edge cache.
  if($r->headers->has('Range'))return $error(416);
  $siteId=(int)$m[1];
  try{
   $site=Website::whereKey($siteId)->where('active',true)->whereNull('remote_server_id')->first();
   if(!$site||($custom?(int)$custom->id!==(int)$site->id:!CentralMedia::enabled($site)))return $error(404);
   return app(CurrentSite::class)->run($site,function()use($r,$site,$m,$error,$custom){
    $article=Article::visible()->where('is_demo',false)->with(['outputs'=>fn($q)=>$q->where('kind','translation')->whereNotNull('approved_at')])->find((int)$m[2]);
    $english=$m[3]==='en';
    if(!$article||!$article->hasEdition($english))return $error(404);
    if($r->query->has('v')&&!hash_equals(CentralMedia::revision($article,$english),(string)$r->query('v')))return $error(404);
    if($m[4]==='featured')$path=$article->editionImage($english);
    else{
     $asset=(int)$m[5];
     if(!in_array($asset,array_map('intval',array_column($article->editionImages($english),'asset_id')),true))return $error(404);
     $path=MediaAsset::find($asset)?->path;
    }
    if(!$path)return $error(404);
    $target=app(NewsImage::class)->path($path,NewsImage::requestedWidth());
    $response=response()->file(Storage::disk('local')->path($target),['Content-Type'=>'image/webp','X-Content-Type-Options'=>'nosniff','Cross-Origin-Resource-Policy'=>'cross-origin']);
    $ttl=$custom?\App\Hosting\CdnCachePolicy::baseline():\App\Hosting\CdnCachePolicy::news($site,$r->query->has('v'));
    if($r->headers->has('Cookie')||$r->headers->has('Authorization'))$ttl=0;
    $response->headers->set('Cache-Control',$ttl?'public, max-age=0, s-maxage='.$ttl.', must-revalidate':'private, no-store');
    if(config('lnn.deployment_role')!=='production'||!$site->search_indexing)$response->headers->set('X-Robots-Tag','noindex, nofollow');
    $response->headers->set('X-News-Image-Cache',$r->attributes->get('news.image.cache','MISS'));
    $response->setEtag(pathinfo($target,PATHINFO_FILENAME),true);
    $response->isNotModified($r);
    return $response->prepare($r);
   });
  }catch(HttpExceptionInterface $e){return $error($e->getStatusCode());}
  catch(\Throwable $e){
   Log::warning('Central media origin unavailable',['website_id'=>$siteId,'exception'=>$e::class]);
   $response=$error(503);$response->headers->set('Retry-After','30');return $response;
  }
 }
}
