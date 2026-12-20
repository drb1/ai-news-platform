<?php
namespace App\Commercial;
use App\Models\CustomerAccount;
use Illuminate\Support\Facades\{DB,Mail,Log};
final class CustomerSecurity{
 public static function verified(CustomerAccount $a):bool{return !$a->verification_required||$a->email_verified_at!==null;}
 public static function mailAvailable():bool{return !app()->environment('production')||!in_array(config('mail.default'),['log','array'],true);}
 public function issue(CustomerAccount $a,string $purpose):void{
  if(!in_array($purpose,['verify','reset'],true)||!self::mailAvailable())return;
  $token=bin2hex(random_bytes(32));
  $sent=DB::transaction(function()use($a,$purpose,$token){
   $a=CustomerAccount::lockForUpdate()->findOrFail($a->id);
   if(!$a->active||$a->setup_hash!==null||($purpose==='verify'&&self::verified($a))||($purpose==='reset'&&!self::verified($a)))return false;
   $old=DB::table('customer_security_tokens')->where('customer_account_id',$a->id)->where('purpose',$purpose)->first();
   $ttl=$purpose==='verify'?1440:60;
   if($old&&strtotime($old->expires_at)>now()->addMinutes($ttl)->subMinute()->timestamp)return false;
   DB::table('customer_security_tokens')->updateOrInsert(['customer_account_id'=>$a->id,'purpose'=>$purpose],['digest'=>hash('sha256',$token),'expires_at'=>now()->addMinutes($purpose==='verify'?1440:60)]);
   return true;
  });
  if(!$sent)return;
  // Code is submitted via POST, not placed in a URL or request log.
  $url=route('platform.customer.security.form',['purpose'=>$purpose]);
  try{Mail::raw("Open ".$url."\nEnter this single-use code: ".$token.($purpose==='verify'?"\nAfter verifying, sign in at ".route('platform.customer.login')." using the email and password you set. Open your linked websites in My websites, or choose a publishing package if you are new.":"")."\nIf you did not request this, ignore this message.",fn($m)=>$m->to($a->email)->subject($purpose==='verify'?'Verify your customer email':'Reset your customer password'));}
  catch(\Throwable $e){Log::warning('Customer security mail unavailable',['exception'=>get_class($e)]);}
 }
 public function consume(string $purpose,string $code,?string $password):bool{
  return DB::transaction(function()use($purpose,$code,$password){
   $digest=hash('sha256',$code);$found=DB::table('customer_security_tokens')->where('purpose',$purpose)->where('digest',$digest)->first();if(!$found)return false;
   $a=CustomerAccount::lockForUpdate()->find($found->customer_account_id);
   $token=DB::table('customer_security_tokens')->where('id',$found->id)->where('digest',$digest)->where('expires_at','>',now())->lockForUpdate()->first();
   if(!$token||!$a||!$a->active||$a->setup_hash!==null)return false;
   if($purpose==='verify'&&!self::verified($a)&&$password!==null){$a->forceFill(['email_verified_at'=>now(),'password'=>$password,'session_version'=>$a->session_version+1])->save();}
   elseif($purpose==='reset'&&self::verified($a)&&$password!==null){
    $a->forceFill(['password'=>$password,'session_version'=>$a->session_version+1])->save();
    \App\Hosting\HostingAutopay::invalidateCustomer($a->id);
   }else return false;
   DB::table('customer_security_tokens')->where('id',$token->id)->delete();
   if($purpose==='verify')app(CustomerNotices::class)->queue($a->id,'welcome:verified:'.$a->id,'Welcome to your publishing account','Your email is verified. Sign in at '.route('platform.customer.login').' using the email and password you set. Manage your existing websites or browse publishing packages. Never share your password.');
   return true;
  });
 }
 public static function sessionValid(\Illuminate\Http\Request $r,CustomerAccount $a):bool{
  return $a->active&&$a->setup_hash===null&&self::verified($a)&&(int)$r->session()->get('customer_id',-1)===(int)$a->id&&(int)$r->session()->get('customer_version',-1)===$a->session_version&&app(CustomerSession::class)->remaining($r->session()->get(CustomerSession::KEY),(int)$a->id,(int)$a->session_version)>0;
 }
 public static function mfaValid(\Illuminate\Http\Request $r,CustomerAccount $a):bool{
  return !$a->totp_secret||($r->session()->get('customer_mfa')===[$a->id,$a->session_version]);
 }
}
