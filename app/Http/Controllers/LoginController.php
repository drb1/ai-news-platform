<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class LoginController {
 public function form(){return view('login');}
 public function login(Request $r){
  $data=$r->validate(['email'=>'required|email','password'=>'required|string|max:1024']);
  $guard=Auth::guard('web');
  if(!$guard->attempt($data+['suspended_at'=>null,'password_setup_pending'=>false]))return back()->withErrors(['email'=>'Invalid sign-in details.'])->onlyInput('email');
  $user=$guard->user();
  if(!app(\App\Tenancy\CurrentSite::class)->get()->members()->where('users.id',$user->id)->exists()){$guard->logout();$r->session()->invalidate();$r->session()->regenerateToken();return back()->withErrors(['email'=>'Invalid sign-in details.']);}
  $user->forceFill(['last_login_at'=>now()])->save();
  $r->session()->forget(['publisher_customer_sso','publisher_sso_challenge']);
  $r->session()->regenerate();$r->session()->put('publisher_session_version',(int)$user->session_version);
  return redirect()->route($user->must_change_password?'publisher.password.change':'admin.index');
 }
 public function logout(Request $r){Auth::guard('web')->logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect()->route('home');}
}
