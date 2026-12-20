<?php
namespace App\Editorial;

use App\Models\Advertisement;
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\Log;

final class CommercialMedia{
 public static function url(Advertisement $ad,?int $width=null):string{
  $site=app(CurrentSite::class)->get();$host=PublisherCdn::deliveryHost($site);
  if(!$ad->media?->videoMime()&&$host&&($site->publisher_profile['commercial_cdn_enabled']??false)===true&&!app(Design::class)->preview()&&(int)$ad->website_id===(int)$site->id)
   return 'https://'.$host.'/media/'.$site->id.'/advertisements/'.$ad->id.'/image'.($width?'?w='.$width:'');
  return route('advertisement.image',$width?['advertisement'=>$ad->id,'w'=>$width]:['advertisement'=>$ad->id]);
 }
 public static function response(Advertisement $ad,?string $width,bool $central=false){
  $asset=$ad->media;
  abort_unless($asset&&MediaObjects::owned($asset->path),404);
  $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
  try{
   if($asset->videoMime()){
    abort_unless($width===null,404);
    return AdCreative::videoResponse($asset,$headers+['Cross-Origin-Resource-Policy'=>'cross-origin']);
   }
   if($width!==null){
    abort_unless(in_array($width,array_map('strval',AdImageDelivery::WIDTHS),true),404);
    $variant=AdImageDelivery::variant($asset,$width);
    if($variant){
     $r=response()->file($variant,$headers+['Content-Type'=>'image/webp','Cross-Origin-Resource-Policy'=>'cross-origin']);
     if($central){
      $ttl=max(0,min(60,(int)config('lnn.news_image_cdn_ttl',0)));
      if($ttl&&!request()->headers->has('Cookie')&&!request()->headers->has('Authorization'))$r->headers->set('Cache-Control','public, max-age=0, s-maxage='.$ttl.', must-revalidate');
     }
     return $r;
    }
   }
   // Only public campaign creatives, never arbitrary media or private originals.
   return MediaObjects::response($asset->path,$headers+['Cross-Origin-Resource-Policy'=>'cross-origin']);
  }catch(\League\Flysystem\FilesystemException|\Aws\Exception\AwsException $e){
   Log::warning('Commercial media storage unavailable',['website_id'=>app(CurrentSite::class)->id(),'campaign_id'=>$ad->id,'exception'=>$e::class]);
   return response('Creative temporarily unavailable.',503,$headers+['Retry-After'=>'30','Content-Type'=>'text/plain']);
  }
 }
}
