<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Security\PlatformTotp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash};
final class PlatformMfaController{
 private function user(Request $r):User{
  $user=Auth::guard('platform')->user();abort_unless($user&&$user->role==='platform_admin'&&!$user->suspended_at,403);
  abort_unless($r->session()->get('platform.password.user')===$user->id&&(string)$r->session()->get('platform.password.version')===(string)$user->session_version&&$r->session()->get('platform.password.until',0)>=now()->timestamp,403,'Sign out and sign in again.');
  return $user;
 }
 public function form(Request $r){
  if(!PlatformTotp::required())return redirect()->route('platform.index');
  $u=$this->user($r);if(PlatformTotp::verified($r,$u))return redirect()->route('platform.index');
  $secret=null;if(!$u->platform_totp_secret){$stored=$r->session()->get('platform.enrollment');$secret=$stored?\Illuminate\Support\Facades\Crypt::decryptString($stored):null;if(!$secret){$secret=PlatformTotp::secret();$r->session()->put('platform.enrollment',\Illuminate\Support\Facades\Crypt::encryptString($secret));}}
  return response()->view('platform.mfa',['secret'=>$secret,'email'=>$u->email])->header('Cache-Control','private, no-store');
 }
 public function verify(Request $r){
  if(!PlatformTotp::required())return redirect()->route('platform.index');
  $u=$this->user($r);$validator=\Illuminate\Support\Facades\Validator::make($r->only('code','password'),['code'=>'required|regex:/^[0-9]{6}$/D','password'=>'required|string|max:1024']);if($validator->fails())return back()->withErrors(['code'=>'Enter the current password and six-digit code.']);$data=$validator->validated();
  if(!Hash::check($data['password'],$u->password))return back()->withErrors(['code'=>'Verification failed.']);
  $ok=DB::transaction(function()use($r,$u,$data){
   $fresh=User::lockForUpdate()->findOrFail($u->id);
   if($fresh->suspended_at||$fresh->role!=='platform_admin'||$fresh->session_version!==$u->session_version)return false;
   $stored=$r->session()->get('platform.enrollment');$secret=$fresh->platform_totp_secret??($stored?\Illuminate\Support\Facades\Crypt::decryptString($stored):null);
   if(!is_string($secret))return false;
   $step=PlatformTotp::match($secret,$data['code'],$fresh->platform_totp_step);
   if($step===null)return false;
   $fresh->forceFill(['platform_totp_secret'=>$secret,'platform_totp_step'=>$step])->save();return true;
  });
  if(!$ok)return back()->withErrors(['code'=>'Invalid or already used authenticator code.']);
  $r->session()->forget(['platform.enrollment','platform.password.user','platform.password.version','platform.password.until']);$r->session()->regenerate();
  $r->session()->put(['platform.mfa.user'=>$u->id,'platform.mfa.version'=>$u->session_version]);
  return redirect()->route('platform.index');
 }
}
