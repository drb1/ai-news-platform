<?php
namespace App\Http\Controllers;
use App\Models\ReaderAccount;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Log};
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\{GoogleProvider,FacebookProvider};
final class ReaderAuthController{
 public function configured(string $provider):bool{
  if(!in_array($provider,['google','facebook'],true))return false;
  $secrets=app(CurrentSite::class)->get()->integration_secrets??[];
  if(($secrets[$provider.'_enabled']??true)!==true||!config('services.'.$provider.'.client_id')||!config('services.'.$provider.'.client_secret'))return false;
  $redirect=(string)config('services.'.$provider.'.redirect');
  $u=parse_url($redirect);
  return is_array($u)&&strtolower($u['host']??'')===strtolower(request()->getHost())&&($u['path']??'')==='/reader/auth/'.$provider.'/callback'&&in_array($u['scheme']??'',['http','https'],true)&&!isset($u['user'])&&!isset($u['pass'])&&!isset($u['query'])&&!isset($u['fragment'])&&(!app()->environment('production')||(($u['scheme']??'')==='https'&&!isset($u['port'])));
 }
 private function driver(string $provider){
  // A new instance for every request prevents a cached Socialite driver retaining
  // another website's client credentials under long-running application workers.
  $class=$provider==='google'?GoogleProvider::class:FacebookProvider::class;
  $driver=Socialite::buildProvider($class,config('services.'.$provider));
  return $driver->setScopes($provider==='google'?['openid','profile']:['public_profile']);
 }
 private function fingerprint(string $provider):string{
  return hash_hmac('sha256',json_encode(config('services.'.$provider),JSON_THROW_ON_ERROR),(string)config('app.key'));
 }
 public function form(Request $r){return response()->view('themes.reader-login',['providers'=>array_values(array_filter(['google','facebook'],fn($p)=>$this->configured($p))),'returnPath'=>$this->returnPath($r->query('return'))])->header('Cache-Control','private, no-store');}
 public function start(Request $r,string $provider){
  if(!$this->configured($provider))return redirect()->route('reader.login')->withErrors(['login'=>'This sign-in provider is not available.']);
  $r->session()->forget(['reader.oauth','state','code_verifier']);
  try{
   $response=$this->driver($provider)->redirect();
   $state=$r->session()->get('state');
   if(!is_string($state)||$state==='')throw new \RuntimeException('Missing OAuth state.');
   $r->session()->put('reader.oauth',['site'=>app(CurrentSite::class)->id(),'provider'=>$provider,'return'=>$this->returnPath($r->input('return')),'expires'=>now()->addMinutes(10)->timestamp,'configuration'=>$this->fingerprint($provider),'state_hash'=>hash('sha256',$state)]);
   $response->headers->set('Cache-Control','private, no-store');return $response;
  }catch(\Throwable $e){$r->session()->forget(['reader.oauth','state','code_verifier']);return $this->failure($r,$provider,$e);}
 }
 public function callback(Request $r,string $provider){
  $flow=$r->session()->pull('reader.oauth');
  $received=$r->query('state');$saved=$r->session()->get('state');
  $valid=$this->configured($provider)&&is_array($flow)&&($flow['site']??null)===app(CurrentSite::class)->id()&&($flow['provider']??null)===$provider&&($flow['expires']??0)>=now()->timestamp&&hash_equals((string)($flow['configuration']??''),$this->fingerprint($provider))&&is_string($received)&&is_string($saved)&&hash_equals($saved,$received)&&hash_equals((string)($flow['state_hash']??''),hash('sha256',$received));
  if(!$valid||$r->filled('error')||!is_string($r->query('code'))||$r->query('code')===''){
   $r->session()->forget(['state','code_verifier']);
   return redirect()->route('reader.login',['return'=>$this->returnPath($flow['return']??null)])->withErrors(['login'=>'Sign-in was cancelled, expired or invalid. Please try again.']);
  }
  try{
   // Do not use stateless(): Socialite must also verify the session state.
   $identity=$this->driver($provider)->user();$subject=(string)$identity->getId();
   if($subject===''||strlen($subject)>191)throw new \RuntimeException('Missing provider identity');
   $reader=ReaderAccount::firstOrCreate(['provider'=>$provider,'provider_subject'=>$subject],['name'=>mb_substr(trim((string)$identity->getName())?:'Reader',0,150)]);
   $avatar=method_exists($identity,'getAvatar')?$identity->getAvatar():null;$u=is_string($avatar)&&strlen($avatar)<=2048?parse_url($avatar):false;$host=strtolower($u['host']??'');
   $allowed=is_array($u)&&($u['scheme']??'')==='https'&&!isset($u['user'])&&!isset($u['pass'])&&!isset($u['port'])&&!isset($u['fragment'])&&($provider==='google'?str_ends_with($host,'.googleusercontent.com'):str_ends_with($host,'.fbcdn.net'));
   $reader->update(['name'=>mb_substr(trim((string)$identity->getName())?:'Reader',0,150),'avatar_url'=>$allowed?$avatar:null]);
   Auth::guard('reader')->login($reader,false);$r->session()->regenerate(true);$r->session()->regenerateToken();
   $target=$this->returnPath($flow['return']);
   return redirect($target.(str_contains($target,'/news/')?'#comments':''))->header('Cache-Control','private, no-store');
  }catch(\Throwable $e){return $this->failure($r,$provider,$e,$flow['return']??null);}
  finally{$r->session()->forget(['state','code_verifier']);}
 }
 private function failure(Request $r,string $provider,\Throwable $e,mixed $return=null){
  Log::warning('Reader OAuth failed',['website_id'=>app(CurrentSite::class)->id(),'provider'=>$provider,'exception'=>get_class($e)]);
  return redirect()->route('reader.login',['return'=>$this->returnPath($return??$r->input('return'))])->withErrors(['login'=>'Social sign-in failed. Please try again.']);
 }
 public function logout(Request $r){Auth::guard('reader')->logout();$r->session()->forget(['reader.oauth','state','code_verifier']);$r->session()->regenerate(true);$r->session()->regenerateToken();return redirect($this->returnPath($r->input('return')))->header('Cache-Control','private, no-store');}
 private function returnPath(mixed $p):string{return is_string($p)&&($p==='/en'||$p==='/'||preg_match('~^/(?:en/)?news/[a-zA-Z0-9_-]+$~D',$p))?$p:'/';}
}
