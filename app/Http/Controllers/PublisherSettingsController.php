<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{AiUsage,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator};
final class PublisherSettingsController{
 const SOCIAL=['facebook','youtube','instagram','x','tiktok','linkedin'];
 const SECRETS=['google_client_id','google_client_secret','facebook_client_id','facebook_client_secret','recaptcha_site_key','recaptcha_secret_key'];
 public function index(Access $access){$access->requireOwner();$site=app(CurrentSite::class)->get();return view('admin.integrations',['site'=>$site,'social'=>self::SOCIAL,'secrets'=>self::SECRETS,'configured'=>array_keys(array_filter($site->integration_secrets??[]))]);}
 public function save(Request $r,Access $access){
  $access->requireOwner();
  $rules=[];foreach(self::SOCIAL as $key)$rules['social_'.$key]='nullable|url:https|max:500';
  foreach(self::SECRETS as $key){$rules[$key]='nullable|string|max:1024';$rules['clear_'.$key]='nullable|boolean';}
  foreach(['google','facebook'] as $provider){$rules[$provider.'_callback']='nullable|string|max:1024|url:http,https';$rules[$provider.'_enabled']='sometimes|boolean';}
  $v=Validator::make($r->only(array_keys($rules)),$rules);$v->after(function($v)use($r){$site=app(CurrentSite::class)->get();foreach(['google','facebook'] as $provider){$field=$provider.'_callback';if(!$r->filled($field))continue;$u=parse_url($r->input($field));if(!is_array($u)||strtolower($u['host']??'')!==strtolower($site->domain)||($u['path']??'')!=='/reader/auth/'.$provider.'/callback'||isset($u['user'])||isset($u['pass'])||isset($u['query'])||isset($u['fragment'])||(app()->environment('production')&&(($u['scheme']??'')!=='https'||isset($u['port']))))$v->errors()->add($field,'Use the exact callback path on this publisher domain (HTTPS in production).');}});if($v->fails())return back()->withErrors($v);
  $d=$v->validated();try{DB::transaction(function()use($d){
   $site=Website::lockForUpdate()->findOrFail(app(CurrentSite::class)->id());$secrets=$site->integration_secrets??[];$links=[];
   foreach(['google','facebook'] as $provider){$key=$provider.'_client_id';if(!empty($secrets[$key])&&(!empty($d['clear_'.$key])||(!empty($d[$key])&&$d[$key]!==$secrets[$key]))&&\App\Models\ReaderAccount::where('provider',$provider)->exists())throw \Illuminate\Validation\ValidationException::withMessages([$key=>'Reader accounts exist for this app. Disable sign-in instead, or arrange an identity migration before changing its client ID.']);}
   foreach(self::SOCIAL as $key)if(!empty($d['social_'.$key]))$links[$key]=$d['social_'.$key];
   foreach(self::SECRETS as $key){if(!empty($d['clear_'.$key]))unset($secrets[$key]);elseif(!empty($d[$key]))$secrets[$key]=$d[$key];}
   foreach(['google','facebook'] as $provider){if(array_key_exists($provider.'_enabled',$d))$secrets[$provider.'_enabled']=(bool)$d[$provider.'_enabled'];$key=$provider.'_callback';if(array_key_exists($key,$d)){if(!empty($d[$key]))$secrets[$key]=$d[$key];else unset($secrets[$key]);}}
   $site->update(['social_links'=>$links,'integration_secrets'=>$secrets]);
  });}catch(\Illuminate\Validation\ValidationException $e){return back()->withErrors($e->errors());}
  return back()->with('notice','Publisher settings saved. Secrets are encrypted.');
 }
 public function monitoring(Access $access){
  $access->requireOwner();$q=AiUsage::where('created_at','>=',now()->subDays(30));
  $totals=(clone $q)->selectRaw('count(*) as attempts, sum(coalesce(input_tokens,0)) as input_tokens, sum(coalesce(output_tokens,0)) as output_tokens, avg(duration_ms) as avg_ms')->first();
  $status=(clone $q)->selectRaw('status,count(*) as total')->groupBy('status')->pluck('total','status');
  $daily=AiUsage::where('created_at','>=',now()->startOfDay())->count();
  return view('admin.monitoring',compact('totals','status','daily')+['recent'=>(clone $q)->latest('id')->paginate(25),'gd'=>extension_loaded('gd')&&function_exists('imagewebp'),'vector'=>config('lnn.vector_backend'),'queue'=>config('queue.default'),'oldestPending'=>AiUsage::whereIn('status',['queued','started'])->oldest('created_at')->value('created_at')]);
 }
}