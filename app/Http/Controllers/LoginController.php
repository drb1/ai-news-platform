<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,RateLimiter};
class LoginController {
 public function form(){return response()->view('login')->header('Cache-Control','private, no-store');}
 public function login(Request $r){
  $data=$r->validate(['email'=>'required|email','password'=>'required|string|max:1024']);
  $site=app(\App\Tenancy\CurrentSite::class)->get();
  $key='newsroom-account:'.hash('sha256',$site->id.'|'.mb_strtolower($data['email']));
  if(RateLimiter::tooManyAttempts($key,8))return back()->withErrors(['email'=>'Too many sign-in attempts. Try again shortly.'])->onlyInput('email');
  RateLimiter::hit($key,60);
  $guard=Auth::guard('web');
  if(!$guard->attempt($data+['suspended_at'=>null,'password_setup_pending'=>false]))return back()->withErrors(['email'=>'Invalid sign-in details.'])->onlyInput('email');
  $user=$guard->user();
  if(!$site->members()->where('users.id',$user->id)->wherePivot('role','!=','suspended')->exists()){$guard->logout();$r->session()->invalidate();$r->session()->regenerateToken();return back()->withErrors(['email'=>'Invalid sign-in details.']);}
  RateLimiter::clear($key);
  $user->forceFill(['last_login_at'=>now()])->save();
  $r->session()->forget(['publisher_customer_sso','publisher_sso_challenge']);
  $r->session()->regenerate(true);$r->session()->put(['publisher_session_version'=>(int)$user->session_version,'publisher_session_site'=>(int)$site->id]);
  return redirect()->route($user->must_change_password?'publisher.password.change':'admin.index');
 }
 public function logout(Request $r){app(\App\Commercial\CustomerSession::class)->revoke($r->session()->get('publisher_customer_sso.portal_session'));Auth::guard('web')->logout();Auth::guard('reader')->logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect()->route('home')->header('Cache-Control','private, no-store');}
}
