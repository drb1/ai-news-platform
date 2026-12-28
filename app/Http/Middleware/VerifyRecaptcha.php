<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
final class VerifyRecaptcha{
 public const RECOVERY_UNAVAILABLE='Password recovery is temporarily unavailable because spam protection (reCAPTCHA) is not configured for this website. Please contact your website administrator.';
 public static function recoveryUnavailable():bool{return (app()->environment('production')||config('reader.captcha_enabled'))&&(!config('reader.captcha_site_key')||!config('reader.captcha_secret'));}
 public static function protectedStaffRoute(Request $r):bool{
  // Only routes that enforce staff authorization qualify. Expired or unauthorized
  // sessions must reach their normal auth/role checks, not a misleading CAPTCHA 503.
  $middleware=$r->route()?->gatherMiddleware()??[];
  return in_array(RequirePlatformAdmin::class,$middleware,true)||in_array(RequireCustomer::class,$middleware,true)
   || (in_array('auth',$middleware,true)&&(in_array('editor',$middleware,true)||in_array(RequirePublisherOwner::class,$middleware,true)));
 }
 public function handle(Request $r,Closure $next){
  // These routes redeem an expiring, single-use code and are rate limited.
  // Code issuance still requires reCAPTCHA.
  if($r->routeIs('platform.customer.security.consume','platform.customer.setup.save'))return $next($r);
  if($r->isMethodSafe()||$r->routeIs('billing.webhook','metrics.impression','metrics.click.record','reader.share','reader.reaction','reader.logout','logout','platform.logout','platform.mfa.verify','reader.activity','newsletter.confirm.submit','newsletter.unsubscribe.submit')||self::protectedStaffRoute($r))return $next($r);
  if(!app()->environment('production')&&!config('reader.captcha_enabled'))return $next($r);
  if(!config('reader.captcha_site_key')||!config('reader.captcha_secret')){
   // Staff passwords have both route/IP and account throttles. Reader OAuth
   // has route throttling and mandatory browser-bound state verification.
   // Keep CAPTCHA fail-closed for all other public submissions.
   if($r->routeIs('login.authenticate','reader.auth'))return $next($r);
   if($r->routeIs('password.email','password.update')){
    $message=self::RECOVERY_UNAVAILABLE;
    if($r->expectsJson())return response()->json(['message'=>$message,'errors'=>['captcha'=>[$message]]],503);
    // Do not disclose or flash passwords, tokens, or the submitted account address.
    return redirect()->route('password.request')->withErrors(['captcha'=>$message]);
   }
   if($r->routeIs('platform.customer.security.send')){
    $message='We could not send a code because spam protection is unavailable. Use the code you already received or contact support.';
    if($r->expectsJson())return response()->json(['message'=>$message,'errors'=>['captcha'=>[$message]]],503);
    return back()->withErrors(['captcha'=>$message]);
   }
   abort(503,'Spam protection is not configured.');
  }
  $token=$r->input('_recaptcha');$action=$r->routeIs('reader.comment')?'comment':'form_submit';$valid=false;
  if(is_string($token)&&strlen($token)<=8192&&$token!==''){
   try{$response=Http::asForm()->connectTimeout(3)->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify',['secret'=>config('reader.captcha_secret'),'response'=>$token]);$data=$response->json();
    $valid=$response->successful()&&($data['success']??false)===true&&empty($data['error-codes'])&&($data['action']??null)===$action&&strtolower((string)($data['hostname']??''))===strtolower($r->getHost())&&is_numeric($data['score']??null)&&(float)$data['score']>=max(0,min(1,(float)config('reader.captcha_score',.5)));
    if(!$valid&&$r->routeIs('platform.authenticate'))\Illuminate\Support\Facades\Log::warning('Platform CAPTCHA rejected',['http_status'=>$response->status(),'success'=>($data['success']??false)===true,'error_codes'=>array_values(array_intersect((array)($data['error-codes']??[]),['missing-input-secret','invalid-input-secret','missing-input-response','invalid-input-response','bad-request','timeout-or-duplicate'])),'hostname_matches'=>strtolower((string)($data['hostname']??''))===strtolower($r->getHost()),'action_matches'=>($data['action']??null)===$action,'score_accepted'=>is_numeric($data['score']??null)&&(float)$data['score']>=max(0,min(1,(float)config('reader.captcha_score',.5)))]);
   }catch(\Throwable $e){$valid=false;if($r->routeIs('platform.authenticate'))\Illuminate\Support\Facades\Log::warning('Platform CAPTCHA provider unavailable',['exception'=>get_class($e)]);}
  }
  if($r->routeIs('platform.authenticate')&&(!is_string($token)||$token===''))\Illuminate\Support\Facades\Log::warning('Platform CAPTCHA token missing');
  $r->request->remove('_recaptcha');
  if(!$valid){$message='Spam verification failed. Please try again.';if($r->expectsJson())return response()->json(['message'=>$message,'errors'=>['captcha'=>[$message]]],422);return back()->withErrors(['captcha'=>$message]);}
  return $next($r);
 }
}