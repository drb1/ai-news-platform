<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class PlatformAuthController {
 public function form(){return Auth::guard('platform')->check()?redirect()->route('platform.index'):view('platform.login');}
 public function login(Request $r){
  $data=$r->validate(['email'=>'required|email|max:255','password'=>'required|string|max:1024']);
  if(!Auth::guard('platform')->attempt($data+['role'=>'platform_admin']))return back()->withErrors(['email'=>'Invalid sign-in details.'])->onlyInput('email');
  $r->session()->regenerate();
  return redirect()->route('platform.index');
 }
 public function logout(Request $r){
  Auth::guard('platform')->logout();$r->session()->invalidate();$r->session()->regenerateToken();
  return redirect()->route('platform.login');
 }
}
