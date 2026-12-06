<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Password,Mail,DB,Log};
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
final class PasswordRecoveryController{
 private function platform(Request $r):bool{return $r->is('platform-admin/*');}
 private function eligible(Request $r,string $email):?User{
  if($this->platform($r))return User::where('role','platform_admin')->where('email',$email)->first();
  return app(CurrentSite::class)->get()->members()->where('email',$email)->whereNull('suspended_at')->first();
 }
 public function form(Request $r){return view('auth.recovery',['platform'=>$this->platform($r),'token'=>null]);}
 public function requestLink(Request $r){
  $d=$r->validate(['email'=>'required|email|max:254']);$user=$this->eligible($r,$d['email']);
  if($user&&!(app()->environment('production')&&config('mail.default')==='log'))try{Password::broker('users')->sendResetLink(['email'=>$user->email],function($u,$token)use($r){
   $url=route($this->platform($r)?'platform.password.reset':'password.reset',['token'=>$token,'email'=>$u->email]);
   Mail::raw("A password reset was requested for your newsroom account. Use this link within 60 minutes:\n".$url."\nIf you did not request this, ignore this message.",fn($m)=>$m->to($u->email)->subject('Reset your newsroom password'));
  });}catch(\Throwable $e){Log::warning('Password reset email unavailable',['exception'=>get_class($e)]);}
  return back()->with('recovery_notice','If the account is eligible, a password reset link will be sent.');
 }
 public function resetForm(Request $r,string $token){return view('auth.recovery',['platform'=>$this->platform($r),'token'=>$token]);}
 public function reset(Request $r){
  $d=$r->validate(['email'=>'required|email|max:254','token'=>'required|string|max:255','password'=>'required|string|min:12|max:72|confirmed']);
  if(!$this->eligible($r,$d['email']))return back()->withErrors(['email'=>'This reset link is invalid or expired.']);
  $status=Password::broker('users')->reset($d,function(User $user,string $password){
   DB::transaction(function()use($user,$password){$locked=User::lockForUpdate()->findOrFail($user->id);abort_if($locked->suspended_at||$locked->email!==$user->email,403);$locked->forceFill(['password'=>$password,'remember_token'=>Str::random(60),'must_change_password'=>false,'password_setup_pending'=>false,'session_version'=>$locked->session_version+1])->save();});
   // Guard-specific session version checks invalidate old logins. Do not delete by a bare
   // numeric user_id: commercial and reader accounts can have the same ID in their own tables.
   event(new PasswordReset($user));
  });
  if($status!==Password::PASSWORD_RESET)return back()->withErrors(['email'=>'This reset link is invalid or expired.']);
  return redirect()->route($this->platform($r)?'platform.login':'login')->with('recovery_notice','Password updated. Sign in with your new password.');
 }
}