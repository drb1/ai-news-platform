<?php
namespace App\Editorial;

use App\Models\Website;
use App\Tenancy\PlatformDomains;

/** Storage location and public delivery hostname are independent. */
class PublisherCdn
{
 public static function allowedHost(Website $site,string $host):bool
 {
  return PlatformDomains::validHost($host)
   && in_array($host,['cdn.'.$site->domain,'media.'.$site->domain],true)
   && !in_array($host,PlatformDomains::reservedHosts(),true);
 }
 public static function customHost(Website $site):?string
 {
  $p=$site->publisher_profile??[];
  $host=$p['publisher_cdn_host']??null;
  if(config('remote.mode')||!$site->active||$site->remote_server_id!==null
   ||($p['publisher_cdn_mode']??null)!=='custom'||!is_string($host)
   ||empty($p['publisher_cdn_verified_at'])||!self::allowedHost($site,$host))return null;
  return $host;
 }
 public static function mode(Website $site):string
 {
  $mode=$site->publisher_profile['publisher_cdn_mode']??null;
  if($mode==='custom')return self::customHost($site)?'custom':'publisher';
  if($mode==='publisher')return 'publisher';
  return CentralMedia::enabled($site)?'shared':'publisher';
 }
 public static function deliveryHost(Website $site):?string
 {
  return match(self::mode($site)){
   'custom'=>self::customHost($site),
   'shared'=>CentralMedia::host(),
   default=>null
  };
 }
 /** Only two derived hostnames are supported. Unknown or colliding hosts are not CDN aliases. */
 private static function candidate(string $host):?Website
 {
  if(config('remote.mode')||!preg_match('/^(?:cdn|media)\.(.+)$/D',$host,$m)
   ||!PlatformDomains::validHost($host)||in_array($host,PlatformDomains::reservedHosts(),true))return null;
  $site=Website::where('domain',$m[1])->where('active',true)->whereNull('remote_server_id')->first();
  if(!$site||Website::where('domain',$host)->exists())return null;
  return $site;
 }
 public static function resolve(string $host):?Website
 {
  $site=self::candidate($host);
  return $site&&self::customHost($site)===$host?$site:null;
 }
 public static function pendingProof(string $host,string $token):bool
 {
  if(!preg_match('/^[a-f0-9]{48}$/D',$token))return false;
  $site=self::candidate($host);$p=$site?->publisher_profile??[];
  return $site&&self::allowedHost($site,$host)&&($p['publisher_cdn_pending_host']??null)===$host&&hash_equals((string)($p['publisher_cdn_pending_token']??''),$token);
 }
 /** TXT only: never send a server HTTP request or credentials to a customer endpoint. */
 public function verifyDns(string $host,string $token):bool
 {
  if(!PlatformDomains::validHost($host)||!preg_match('/^[a-f0-9]{48}$/D',$token))return false;
  foreach(@dns_get_record('_news-platform-cdn.'.$host.'.',DNS_TXT)?:[] as $record){
   if(hash_equals('news-platform-cdn='.$token,(string)($record['txt']??'')))return true;
  }
  return false;
 }
}
