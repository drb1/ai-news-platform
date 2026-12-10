<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Runs outside the web session middleware. Never allow edge caching of private pages. */
final class PublicImageCdn{
 public function handle(Request $r,Closure $next){
  $response=$next($r);
  $ttl=max(0,min(60,(int)config('lnn.news_image_cdn_ttl',0)));
  if(!$ttl||!$r->attributes->get('news.image.cdn_eligible')||!$r->routeIs('article.image','article.inlineImage')
   ||!in_array($response->getStatusCode(),[200,304],true))return $response;
  if(!$r->isMethodSafe()||$r->headers->has('Cookie')||$r->headers->has('Authorization')||$r->headers->has('Range')
   ||array_diff(array_keys($r->query()),['edition','w']))return $response;
  // Anonymous image-only response: do not share a newly minted session cookie at the edge.
  $response->headers->remove('Set-Cookie');
  $response->headers->set('Cache-Control','public, max-age=0, s-maxage='.$ttl.', must-revalidate');
  return $response;
 }
}
