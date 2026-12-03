<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class RequirePlatformAdmin {
 public function handle(Request $request,Closure $next) {
  $user=Auth::guard('platform')->user();
  if (!$user) return redirect()->route('platform.login');
  abort_unless($user->role==='platform_admin'&&!$user->suspended_at,403);
  if(\App\Security\PlatformTotp::required()&&!\App\Security\PlatformTotp::verified($request,$user))return redirect()->route('platform.mfa.form');
  return $next($request);
 }
}
