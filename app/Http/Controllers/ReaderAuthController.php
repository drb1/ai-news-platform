<?php
namespace App\Http\Controllers;
use App\Models\ReaderAccount;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
final class ReaderAuthController{
 public function configured(string $provider):bool{
  if(!in_array($provider,['google','facebook'],true)||!config('services.'.$provider.'.client_id')||!config('services.'.$provider.'.client_secret'))return false;
  $redirect=parse_url((string)config('services.'.$provider.'.redirect'));
  return is_array($redirect)&&strtolower($redirect['host']??'')===strtolower(request()->getHost())&&($redirect['path']??'')==='/reader/auth/'.$provider.'/callback'&&(!app()->environment('production')||($redirect['scheme']??'')==='https');
 }
 public function form(){return view('themes.reader-login',['providers'=>array_values(array_filter(['google','facebook'],fn($p)=>$this->configured($p)))]);}
 public function start(Request $r,string $provider){abort_unless($this->configured($provider),503,'Social sign-in is not configured.');$r->session()->put('reader.oauth',['site'=>app(CurrentSite::class)->id(),'provider'=>$provider,'return'=>$this->returnPath($r->input('return'))]);return Socialite::driver($provider)->redirect();}
 public function callback(Request $r,string $provider){
  $state=$r->session()->pull('reader.oauth');abort_unless($this->configured($provider)&&is_array($state)&&$state['site']===app(CurrentSite::class)->id()&&$state['provider']===$provider,403);
  try{$identity=Socialite::driver($provider)->user();$subject=(string)$identity->getId();if($subject===''||strlen($subject)>191)throw new \RuntimeException('Missing provider identity');
   $reader=ReaderAccount::firstOrCreate(['provider'=>$provider,'provider_subject'=>$subject],['name'=>mb_substr(trim((string)$identity->getName())?:'Reader',0,150)]);
   Auth::guard('reader')->login($reader);$r->session()->regenerate();
   return redirect($this->returnPath($state['return']).'#comments');
  }catch(\Throwable){return redirect()->route('reader.login')->withErrors(['login'=>'Social sign-in failed. Please try again.']);}
 }
 public function logout(Request $r){Auth::guard('reader')->logout();$r->session()->regenerate();$r->session()->regenerateToken();return redirect()->route('home');}
 private function returnPath(mixed $p):string{return is_string($p)&&preg_match('~^/(?:en/)?news/[a-zA-Z0-9_-]+$~D',$p)?$p:'/';}
}