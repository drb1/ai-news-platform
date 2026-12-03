<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
final class VerifyRecaptcha{
 public static function authenticatedStaffRoute(Request $r):bool{
  $middleware=$r->route()?->gatherMiddleware()??[];
  if(in_array(RequirePlatformAdmin::class,$middleware,true))return $r->user('platform')?->role==='platform_admin';
  if(!in_array('auth',$middleware,true)||(!in_array('editor',$middleware,true)&&!in_array(RequirePublisherOwner::class,$middleware,true)))return false;
  return $r->user('web')!==null;
 }
 public function handle(Request $r,Closure $next){
  if($r->isMethodSafe()||$r->routeIs('billing.webhook','metrics.impression','reader.share','reader.logout','logout','platform.logout','reader.activity')||self::authenticatedStaffRoute($r))return $next($r);
  if(!app()->environment('production')&&!config('reader.captcha_enabled'))return $next($r);
  if(!config('reader.captcha_site_key')||!config('reader.captcha_secret'))abort(503,'Spam protection is not configured.');
  $token=$r->input('_recaptcha');$action=$r->routeIs('reader.comment')?'comment':'form_submit';$valid=false;
  if(is_string($token)&&strlen($token)<=8192&&$token!==''){
   try{$response=Http::asForm()->connectTimeout(3)->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify',['secret'=>config('reader.captcha_secret'),'response'=>$token]);$data=$response->json();
    $valid=$response->successful()&&($data['success']??false)===true&&empty($data['error-codes'])&&($data['action']??null)===$action&&strtolower((string)($data['hostname']??''))===strtolower($r->getHost())&&is_numeric($data['score']??null)&&(float)$data['score']>=max(0,min(1,(float)config('reader.captcha_score',.5)));
   }catch(\Throwable){$valid=false;}
  }
  $r->request->remove('_recaptcha');
  if(!$valid){$message='Spam verification failed. Please try again.';if($r->expectsJson())return response()->json(['message'=>$message,'errors'=>['captcha'=>[$message]]],422);return back()->withErrors(['captcha'=>$message]);}
  return $next($r);
 }
}