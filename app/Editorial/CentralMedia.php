<?php
namespace App\Editorial;

use App\Models\{Article,Website};
use App\Tenancy\{CurrentSite,PlatformDomains};
use App\Themes\Design;

final class CentralMedia{
 public static function host():string{
  $host=strtolower(trim((string)config('lnn.central_media_host','')));
  if(config('remote.mode')||!PlatformDomains::validHost($host)||in_array($host,[PlatformDomains::publicHost(),PlatformDomains::baseDomain(),strtolower((string)config('lnn.platform_host'))],true))return '';
  return $host;
 }
 public static function enabled(Website $site):bool{
  return self::host()!==''&&$site->active&&$site->remote_server_id===null&&($site->publisher_profile['central_media_enabled']??false)===true;
 }
 private static function base(Article $article,bool $english):?string{
  $site=app(CurrentSite::class)->get();$host=PublisherCdn::deliveryHost($site);
  if(!$host||(int)$article->website_id!==(int)$site->id||$article->is_demo||$article->status!=='published'||!$article->published_at||$article->published_at->isFuture()||app(Design::class)->preview())return null;
  // Only an available edition is eligible. Existing publisher URLs remain usable.
  if(!$article->hasEdition($english))return null;
  return 'https://'.$host.'/media/'.$site->id.'/'.$article->id.'/'.($english?'en':'ne');
 }
 public static function revision(Article $article,bool $english):string{
  $d=app(Design::class)->current();$logo=app(Design::class)->logo($d);
  return substr(hash('sha256',json_encode([NewsImage::VERSION,$article->id,$english,$article->revision,$article->editionImage($english),$article->editionImages($english),$d['name'],$logo?->path],JSON_THROW_ON_ERROR)),0,24);
 }
 private static function versionQuery(Article $article,bool $english):string{
  $site=app(CurrentSite::class)->get();
  return ($site->publisher_profile['versioned_cdn_urls']??false)===true?'?v='.self::revision($article,$english):'';
 }
 public static function featured(Article $article,bool $english,bool $absolute=true,bool $explicitEdition=true):string{
  $base=self::base($article,$english);
  return $base?$base.'/featured.webp'.self::versionQuery($article,$english):route('article.image',($explicitEdition||$article->retainedEdition($english))?['article'=>$article->slug,'edition'=>$english?'en':'ne']:$article->slug,$absolute);
 }
 public static function inline(Article $article,int $asset,bool $english):string{
  $base=self::base($article,$english);
  return $base?$base.'/inline/'.$asset.'.webp'.self::versionQuery($article,$english):route('article.inlineImage',['article'=>$article->slug,'asset'=>$asset]);
 }
 public static function isCentralUrl(string $url):bool{
  return self::host()!==''&&str_starts_with($url,'https://'.self::host().'/media/');
 }
}
