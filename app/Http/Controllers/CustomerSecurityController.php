<?php
namespace App\Http\Controllers;
use App\Commercial\{CustomerSecurity,CustomerSession};
use App\Models\CustomerAccount;
use App\Security\PlatformTotp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash,Crypt};
use Illuminate\Validation\ValidationException;
final class CustomerSecurityController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function registration():void{$this->central();abort_unless(config('commercial.registration_enabled')&&CustomerSecurity::mailAvailable(),404);}
 private function passwordRules():array{return ['password'=>'required|string|min:12|max:72|confirmed'];}
 private function bytes(string $password):void{if(strlen($password)>72)throw ValidationException::withMessages(['password'=>'Use at most 72 bytes.']);}
 public function registerForm(){$this->registration();return view('customer.register');}
 public function register(Request $r,CustomerSecurity $security){
  $this->registration();$d=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:254']+$this->passwordRules());$this->bytes($d['password']);$email=strtolower($d['email']);
  // Atomic unique email claim; never replace an existing password or account.
  $a=DB::transaction(function()use($d,$email){
   $created=DB::table('customer_accounts')->insertOrIgnore(['name'=>$d['name'],'email'=>$email,'password'=>Hash::make($d['password']),'active'=>true,'verification_required'=>true,'session_version'=>0,'created_at'=>now(),'updated_at'=>now()]);
   $a=CustomerAccount::where('email',$email)->first();
   if($a&&$created===1)app(\App\Commercial\CustomerNotices::class)->signup($a);
   return $a;
  });
  if($a)$security->issue($a,'verify');
  return redirect()->route('platform.customer.security.form','verify')->with('notice','If eligible, an email verification code has been sent.');
 }
 public function form(string $purpose){$this->central();abort_unless(in_array($purpose,['verify','reset'],true),404);return view('customer.security-code',compact('purpose'));}
 public function send(Request $r,string $purpose,CustomerSecurity $security){
  $this->central();abort_unless(in_array($purpose,['verify','reset'],true),404);
  $d=$r->validate(['email'=>'required|email|max:254']);if($a=CustomerAccount::where('email',strtolower($d['email']))->first())$security->issue($a,$purpose);
  return back()->with('notice','If eligible, a code has been sent.');
 }
 public function consume(Request $r,string $purpose,CustomerSecurity $security){
  $this->central();abort_unless(in_array($purpose,['verify','reset'],true),404);
  $d=$r->validate(['code'=>'required|regex:/^[a-f0-9]{64}$/D']+ $this->passwordRules());
  if(isset($d['password']))$this->bytes($d['password']);
  if(!$security->consume($purpose,$d['code'],$d['password']??null))return back()->withErrors(['code'=>'Invalid or expired code.']);
  return redirect()->route('platform.customer.login')->with('notice',$purpose==='reset'?'Password updated. Your authenticator remains enabled.':'Email verified. Sign in.');
 }
 private function account(Request $r):CustomerAccount{
  $this->central();$a=Auth::guard('customer')->user();abort_unless($a&&CustomerSecurity::sessionValid($r,$a),403);return $a;
 }
 public function mfaForm(Request $r){
  $a=$this->account($r);$secret=null;
  if(!$a->totp_secret){
   $stored=$r->session()->get('customer_enrollment');$secret=$stored?Crypt::decryptString($stored):PlatformTotp::secret();$r->session()->put('customer_enrollment',Crypt::encryptString($secret));
  }
  return view('customer.mfa',['secret'=>$secret,'enabled'=>(bool)$a->totp_secret]);
 }
 public function mfa(Request $r){
  $a=$this->account($r);$d=$r->validate(['password'=>'required|string|max:1024','code'=>'required|regex:/^[0-9]{6}$/D','action'=>'required|in:verify,disable']);
  $ok=DB::transaction(function()use($r,$a,$d){
   $fresh=CustomerAccount::lockForUpdate()->findOrFail($a->id);
   if(!CustomerSecurity::sessionValid($r,$fresh)||!Hash::check($d['password'],$fresh->password))return false;
   $stored=$r->session()->get('customer_enrollment');$secret=$fresh->totp_secret??($stored?Crypt::decryptString($stored):null);
   if(!$secret||($d['action']==='disable'&&(!$fresh->totp_secret||!CustomerSecurity::mfaValid($r,$fresh))))return false;
   $step=PlatformTotp::match($secret,$d['code'],$fresh->totp_step);if($step===null)return false;
   $change=!$fresh->totp_secret||$d['action']==='disable';
   $fresh->forceFill(['totp_secret'=>$d['action']==='disable'?null:$secret,'totp_step'=>$d['action']==='disable'?null:$step,'session_version'=>$fresh->session_version+($change?1:0)])->save();
   if($change)\App\Hosting\HostingAutopay::invalidateCustomer($fresh->id);
   $r->session()->put(['customer_version'=>$fresh->session_version,'customer_mfa'=>[$fresh->id,$fresh->session_version]]);return true;
  });
  if(!$ok)return back()->withErrors(['code'=>'Verification failed or code already used.']);
  $r->session()->forget('customer_enrollment');
  if((int)$r->session()->get('customer_version')!==(int)$a->session_version){
   $sessions=app(CustomerSession::class);$sessions->revoke($r->session()->pull(CustomerSession::KEY));
   $r->session()->put(CustomerSession::KEY,$sessions->start($a->fresh()));
  }
  $r->session()->regenerate(true);return redirect()->route('platform.customer.index');
 }
}
