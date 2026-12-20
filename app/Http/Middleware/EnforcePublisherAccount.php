<?php
namespace App\Http\Middleware;
use App\Commercial\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EnforcePublisherAccount {
 public function handle(Request $r,Closure $next){
  if($r->is('platform-admin','platform-admin/*')||strtolower($r->getHost())===\App\Tenancy\PlatformDomains::publicHost())return $next($r);
  $reader=Auth::guard('reader');
  if($reader->user()&&$reader->viaRemember()){$reader->logout();$r->session()->regenerate(true);}
  $user=Auth::guard('web')->user();
  if(!$user)return $next($r);
  $site=app(\App\Tenancy\CurrentSite::class)->get();
  $bound=$r->session()->get('publisher_session_site');
  $sso=$r->session()->get('publisher_customer_sso');
  $ssoValid=is_array($sso)&&($sso['user_id']??null)===$user->id&&($sso['hostname']??null)===strtolower($r->getHost())&&app(\App\Commercial\PublisherOwnerSignIn::class)->validSession($sso,app(\App\Tenancy\CurrentSite::class)->get());
  if($ssoValid&&$r->is('newsroom','newsroom/*')){
   $sessions=app(CustomerSession::class);
   // Only trusted UI activity requests or document navigation extend the shared deadline.
   // Background AI/status polling and ordinary public-reader requests must not keep it alive.
   $interactive=$r->routeIs('admin.activity')?$r->isMethod('POST'):$r->headers->get('Sec-Fetch-Mode')==='navigate';
   $remaining=$interactive
    ?$sessions->touch($sso['portal_session'],(int)$sso['customer_id'],(int)$sso['customer_version'])
    :$sessions->remaining($sso['portal_session'],(int)$sso['customer_id'],(int)$sso['customer_version']);
   $ssoValid=$remaining>0;
   if($ssoValid)$r->attributes->set('customer_session_remaining',$remaining);
  }
  if(($bound!==null&&(int)$bound!==(int)$site->id)||Auth::guard('web')->viaRemember()||($sso!==null&&!$ssoValid)||$user->suspended_at||($user->password_setup_pending&&!$ssoValid)||(int)$r->session()->get('publisher_session_version',0)!==(int)$user->session_version){
   Auth::guard('web')->logout();$r->session()->invalidate();$r->session()->regenerateToken();
   if($r->expectsJson())return response()->json(['message'=>'Sign in again.'],401);
   if($r->isMethodSafe()&&!$r->is('newsroom','newsroom/*','login'))return redirect()->route('home')->header('Cache-Control','private, no-store');
   return redirect()->route('login')->withErrors(['email'=>'Your session has ended. Sign in again.'])->header('Cache-Control','private, no-store');
  }
  if($user->must_change_password&&!$ssoValid&&$r->is('newsroom','newsroom/*')&&!$r->routeIs('publisher.password.change','publisher.password.save','logout')){
   if($r->expectsJson())return response()->json(['message'=>'Change your temporary password first.'],403);
   return redirect()->route('publisher.password.change');
  }
  return $next($r);
 }
}
