<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class PlatformAuthController {
 public function form(){return Auth::guard('platform')->check()?redirect()->route('platform.index'):view('platform.login');}
 public function login(Request $r){
  $data=$r->validate(['email'=>'required|email|max:255','password'=>'required|string|max:1024']);
  if(!Auth::guard('platform')->attempt($data+['role'=>'platform_admin','suspended_at'=>null]))return back()->withErrors(['email'=>'Invalid sign-in details.'])->onlyInput('email');
  $r->session()->regenerate();$r->session()->forget(['platform.mfa','platform.enrollment','platform.password']);
  $user=Auth::guard('platform')->user();
  $r->session()->put(['platform.session.user'=>(int)$user->id,'platform.session.version'=>(int)$user->session_version]);
  $r->session()->put(['platform.password.user'=>$user->id,'platform.password.version'=>$user->session_version,'platform.password.until'=>now()->addMinutes(10)->timestamp]);
  return redirect()->route(\App\Security\PlatformTotp::required()?'platform.mfa.form':'platform.index');
 }
 public function logout(Request $r){
  Auth::guard('platform')->logout();$r->session()->invalidate();$r->session()->regenerateToken();
  return redirect()->route('platform.login');
 }
}
