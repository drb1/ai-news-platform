<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Resolve proxy configuration after Laravel has loaded environment/config.
 * Trust only explicitly configured proxy addresses, never arbitrary clients.
 */
final class TrustDeploymentProxy {
 public function handle(Request $request,Closure $next){
  $previous=Request::getTrustedProxies();$headers=Request::getTrustedHeaderSet();
  $proxies=array_values(array_filter((array)config('lnn.trusted_proxies',[]),function($entry){
   if(!is_string($entry))return false;
   $parts=explode('/',$entry);$ip=$parts[0];
   if(!filter_var($ip,FILTER_VALIDATE_IP)||count($parts)>2)return false;
   if(count($parts)===1)return true;
   $max=str_contains($ip,':')?128:32;
   return ctype_digit($parts[1])&&(int)$parts[1]>0&&(int)$parts[1]<=$max;
  }));
  Request::setTrustedProxies($proxies,Request::HEADER_X_FORWARDED_FOR|Request::HEADER_X_FORWARDED_PROTO|Request::HEADER_X_FORWARDED_PORT);
  // The external scheme is an operator-controlled deployment setting, not a
  // forwarded header from an untrusted client. Never force a single tenant host.
  $force=config('lnn.force_https')??(app()->environment('production')&&parse_url((string)config('app.url'),PHP_URL_SCHEME)==='https');
  if($force)URL::forceScheme('https');
  try{return $next($request);}
  finally{
   if($force)URL::forceScheme(null);
   Request::setTrustedProxies($previous,$headers);
  }
 }
}
