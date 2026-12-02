<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;use Illuminate\Support\Facades\Auth;
class LoginController {
 public function form(){return view('login');}
 public function login(Request $r){$data=$r->validate(['email'=>'required|email','password'=>'required|string']);if(!Auth::attempt($data))return back()->withErrors(['email'=>'Invalid sign-in details.'])->onlyInput('email');if(!app(\App\Tenancy\CurrentSite::class)->get()->members()->where('users.id',Auth::id())->exists()){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return back()->withErrors(['email'=>'Invalid sign-in details.']);}$r->session()->regenerate();return redirect()->route('admin.index');}
 public function logout(Request $r){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect()->route('home');}
}
