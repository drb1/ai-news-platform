<?php
namespace App\Tenancy;

use Illuminate\Validation\ValidationException;

final class PlatformDomains {
 private const RESERVED=['admin','deploy','send','rsend','api','app','www','mail','smtp','imap','pop','ftp','cdn','assets','static','status','support','billing','auth','login','platform','root','ns','ns1','ns2','autodiscover','webmail'];
 public static function publicHost():string{return strtolower(trim((string)config('lnn.public_host','')));}
 public static function baseDomain():string{return strtolower(trim((string)config('lnn.publisher_base_domain','')));}
 public static function reservedHosts():array{return array_values(array_unique(array_filter([self::publicHost(),self::baseDomain(),strtolower(trim((string)config('lnn.central_media_host',''))),strtolower((string)config('lnn.platform_host','localhost'))])));}
 public static function validHost(string $host):bool{return strlen($host)<=253 && (bool)preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host);}
 /** The public apex may also be the managed publisher suffix; admin must remain separate. */
 public static function validConfiguration():bool{
  $public=self::publicHost();$admin=strtolower((string)config('lnn.platform_host','localhost'));$base=self::baseDomain();
  return self::validHost($public)&&self::validHost($admin)&&$public!==$admin&&($base===''||(self::validHost($base)&&$base!==$admin));
 }
 public static function managed(string $host):bool{
  $base=self::baseDomain();
  if($base===''||!self::validHost($base)||!str_ends_with($host,'.'.$base)||in_array($host,self::reservedHosts(),true))return false;
  $label=substr($host,0,-strlen($base)-1);
  return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$label)&&!in_array($label,self::RESERVED,true);
 }
 public static function domainFor(string $input,string $slug):string{
  $host=strtolower(trim($input));
  if($host===''){
   $base=self::baseDomain();
   if(!self::validHost($base))throw ValidationException::withMessages(['domain'=>'Enter a custom domain or configure the platform publisher base domain.']);
   $host=strtolower(trim($slug)).'.'.$base;
   if(!self::managed($host))throw ValidationException::withMessages(['domain'=>'Choose an available, non-reserved DNS-compatible publisher slug.']);
  }
  $base=self::baseDomain();
  if(in_array($host,self::reservedHosts(),true)||($base!==''&&str_ends_with($host,'.'.$base)&&!self::managed($host)))throw ValidationException::withMessages(['domain'=>'This domain is reserved by the platform.']);
  return $host;
 }
}
