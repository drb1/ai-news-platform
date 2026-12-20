<?php
namespace App\Http\Middleware;
use App\Commercial\{CustomerSecurity,CustomerSession};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class RequireCustomer{
 public function handle(Request $r,Closure $next){
  abort_if(config('remote.mode'),404);
  $a=Auth::guard('customer')->user();$sessions=app(CustomerSession::class);
  if(!$a||Auth::guard('customer')->viaRemember()||!CustomerSecurity::sessionValid($r,$a))return $this->expired($r,$sessions);
  if(!CustomerSecurity::mfaValid($r,$a)&&!$r->routeIs('platform.customer.logout','platform.customer.mfa','platform.customer.mfa.save','platform.customer.activity')){
   if($r->expectsJson())return response()->json(['message'=>'Complete account verification first.'],403);
   return redirect()->route('platform.customer.mfa');
  }
  $token=$r->session()->get(CustomerSession::KEY);
  // A read-only status check never extends inactivity. Normal portal navigation and the explicit POST activity endpoint do.
  $remaining=$r->routeIs('platform.customer.activity')&&!$r->isMethod('POST')
   ?$sessions->remaining($token,(int)$a->id,(int)$a->session_version)
   :($r->routeIs('platform.customer.logout')?$sessions->remaining($token,(int)$a->id,(int)$a->session_version):$sessions->touch($token,(int)$a->id,(int)$a->session_version));
  if(!$remaining)return $this->expired($r,$sessions);
  $r->attributes->set('customer_session_remaining',$remaining);
  return $next($r);
 }
 private function expired(Request $r,CustomerSession $sessions){
  if(Auth::guard('customer')->check()||$r->session()->has('customer_id')||$r->session()->has(CustomerSession::KEY))$sessions->clear($r);
  if($r->expectsJson())return response()->json(['message'=>'Your customer session has ended. Sign in again.'],401,['Cache-Control'=>'private, no-store']);
  return redirect()->route('platform.customer.login')->with('notice','Your customer session has ended. Sign in again.')->header('Cache-Control','private, no-store');
 }
}
