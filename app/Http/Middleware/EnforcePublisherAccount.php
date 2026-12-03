<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EnforcePublisherAccount {
 public function handle(Request $r,Closure $next){
  if($r->is('platform-admin','platform-admin/*'))return $next($r);
  $user=Auth::guard('web')->user();
  if(!$user)return $next($r);
  if($user->suspended_at||$user->password_setup_pending||(int)$r->session()->get('publisher_session_version',0)!==(int)$user->session_version){
   Auth::guard('web')->logout();$r->session()->invalidate();$r->session()->regenerateToken();
   if($r->expectsJson())return response()->json(['message'=>'Sign in again.'],401);
   return redirect()->route('login')->withErrors(['email'=>'Your session has ended. Sign in again.']);
  }
  if($user->must_change_password&&$r->is('newsroom','newsroom/*')&&!$r->routeIs('publisher.password.change','publisher.password.save','logout')){
   if($r->expectsJson())return response()->json(['message'=>'Change your temporary password first.'],403);
   return redirect()->route('publisher.password.change');
  }
  return $next($r);
 }
}
