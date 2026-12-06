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
  // Password changes and session revocations must apply even with MFA disabled.
  if((int)$request->session()->get('platform.session.user',-1)!==(int)$user->id||(int)$request->session()->get('platform.session.version',-1)!==(int)$user->session_version){
   Auth::guard('platform')->logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('platform.login');
  }
  if(\App\Security\PlatformTotp::required()&&!\App\Security\PlatformTotp::verified($request,$user)){
   if($request->session()->get('platform.password.user')!==$user->id||(string)$request->session()->get('platform.password.version')!==(string)$user->session_version||$request->session()->get('platform.password.until',0)<now()->timestamp){Auth::guard('platform')->logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('platform.login');}
   return redirect()->route('platform.mfa.form');
  }
  return $next($request);
 }
}
