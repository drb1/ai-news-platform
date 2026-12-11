<?php
namespace App\Http\Controllers;
use App\Editorial\{CentralMedia,PublicFeed};
use App\Hosting\{CloudflareCdn,CdnPurgeQueue,CdnCachePolicy};
use App\Models\{CdnSetting,PlatformAudit,Website};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;

final class CdnController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,int $id,array $details=[]):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'cdn.'.$action,'subject_type'=>'Website','subject_id'=>$id,'details'=>$details]);}
 private function back(string $message){return redirect()->route('platform.cdn.index')->with('notice',$message);}
 public function index(CloudflareCdn $api){
  $this->central();
  return view('platform.cdn',['settings'=>$api->settings(),'sites'=>Website::orderBy('id')->paginate(30),'host'=>CentralMedia::host(),'ttl'=>CdnCachePolicy::baseline(),'pending'=>DB::table('cdn_purges')->count(),'failed'=>DB::table('cdn_purges')->whereNotNull('last_error')->count(),'dnsPending'=>DB::table('cdn_dns_jobs')->count(),'dnsFailed'=>DB::table('cdn_dns_jobs')->whereNotNull('last_error')->count()]);
 }
 public function save(Request $r,CloudflareCdn $api){
  $this->central();$d=$r->validate(['zone_id'=>'required|regex:/^[a-f0-9]{32}$/D','zone_name'=>'required|string|max:253','cdn_api_token'=>'nullable|string|min:20|max:512','origin_ipv4'=>'nullable|ipv4','auto_dns'=>'nullable|boolean']);
  $old=$api->settings();$token=$d['cdn_api_token']??$old?->token;
  if(!$token)throw ValidationException::withMessages(['cdn_api_token'=>'Enter a scoped Cloudflare API token.']);
  $s=new CdnSetting(['zone_id'=>$d['zone_id'],'zone_name'=>strtolower(trim($d['zone_name'])),'token'=>$token,'origin_ipv4'=>$d['origin_ipv4']??null,'auto_dns'=>$r->boolean('auto_dns')]);
  try{$api->verify($s);}catch(\Throwable){return $this->back('Connection failed. Check zone ID, active zone and Zone Read permission. Existing configuration retained.');}
  if($s->auto_dns&&(!filter_var($s->origin_ipv4,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)||\App\Tenancy\PlatformDomains::baseDomain()!==$s->zone_name))throw ValidationException::withMessages(['origin_ipv4'=>'Automatic DNS requires a public origin IPv4 and matching publisher base domain.']);
  DB::transaction(function()use($s){$target=CdnSetting::find(1)??new CdnSetting;$target->id=1;$target->fill(['zone_id'=>$s->zone_id,'zone_name'=>$s->zone_name,'token'=>$s->token,'origin_ipv4'=>$s->origin_ipv4,'auto_dns'=>$s->auto_dns]);$target->save();$this->audit('settings_saved',1,['zone'=>$s->zone_name,'auto_dns'=>$s->auto_dns]);});
  return $this->back('Cloudflare zone verified; settings encrypted and saved. Purge, DNS and analytics permissions are checked separately when used.');
 }
 public function publisher(Request $r,int $website){
  $this->central();$r->validate(['enabled'=>'required|boolean','commercial'=>'nullable|boolean','versioned'=>'nullable|boolean','news_cdn_ttl'=>'nullable|integer|in:0,60,300,900,3600','ttl_confirm'=>'nullable|accepted']);
  DB::transaction(function()use($r,$website){$site=Website::whereNull('remote_server_id')->lockForUpdate()->findOrFail($website);
   abort_if($r->boolean('enabled')&&(!$site->active||CentralMedia::host()===''||Website::where('domain',CentralMedia::host())->exists()),422,'An active local publisher and unused central CDN host are required.');
   $profile=$site->publisher_profile??[];$profile['central_media_enabled']=$r->boolean('enabled');$profile['commercial_cdn_enabled']=$r->boolean('enabled')&&$r->boolean('commercial');$profile['versioned_cdn_urls']=$r->boolean('enabled')&&$r->boolean('versioned');if($r->filled('news_cdn_ttl')){
    $requested=(int)$r->input('news_cdn_ttl');
    if($requested>CdnCachePolicy::baseline()&&(!$profile['versioned_cdn_urls']||!$r->boolean('ttl_confirm')||!CdnSetting::whereKey(1)->exists()))throw ValidationException::withMessages(['news_cdn_ttl'=>'Extended TTL requires revisioned URLs, configured Cloudflare and explicit acknowledgement.']);
    $profile['news_cdn_ttl']=$requested;
   }else{unset($profile['news_cdn_ttl']);}
   if(!$profile['versioned_cdn_urls']&&($profile['news_cdn_ttl']??0)>CdnCachePolicy::baseline())unset($profile['news_cdn_ttl']);
   $site->update(['publisher_profile'=>$profile]);
   $this->audit('publisher_settings',$site->id,['enabled'=>$profile['central_media_enabled'],'commercial'=>$profile['commercial_cdn_enabled'],'versioned'=>$profile['versioned_cdn_urls'],'news_cdn_ttl'=>$profile['news_cdn_ttl']??null]);
   DB::afterCommit(fn()=>PublicFeed::invalidate($site->id));
  });return $this->back('Publisher CDN preferences saved. Existing edge entries may remain until a successful purge or their previous TTL expires.');
 }
 public function purge(Request $r,int $website){
  $this->central();$r->validate(['confirm'=>'accepted']);$site=Website::findOrFail($website);
  abort_unless(app(CloudflareCdn::class)->settings(),422,'Configure Cloudflare first.');
  if(!CdnPurgeQueue::enqueue($site->id))return $this->back('Purge could not be queued. Check the configured host, database and application logs.');$this->audit('purge_requested',$site->id);return $this->back('Publisher purge queued. Check pending and failed counts; not yet confirmed by Cloudflare.');
 }
 public function dns(int $website,CloudflareCdn $api){
  $this->central();$site=Website::findOrFail($website);$s=$api->settings();abort_unless($s,422,'Configure Cloudflare first.');
  try{$result=$api->ensureDns($s,$site);}catch(\Throwable){return $this->back('DNS provisioning failed or conflicts with an existing record. No existing record was overwritten.');}
  $this->audit('dns_'.$result,$site->id);return $this->back('DNS record '.$result.'. Dokploy routing and valid origin TLS are still required.');
 }
 public function analytics(Request $r,CloudflareCdn $api){
  $this->central();$d=$r->validate(['website'=>'nullable|integer|exists:websites,id']);$s=$api->settings();abort_unless($s,422,'Configure Cloudflare first.');
  $site=isset($d['website'])?Website::findOrFail($d['website']):null;
  try{$stats=$api->analytics($s,$site);}catch(\Throwable){return $this->back('Analytics unavailable. Check Analytics Read permission and dataset availability.');}
  return redirect()->route('platform.cdn.index')->with('cdn_stats',$stats+['scope'=>$site?->domain??'All central media']);
 }
 public function health(){
  $this->central();$healthy=app(\App\Hosting\CdnOperations::class)->health();abort_if($healthy===null,422,'Configure the verified CDN zone first.');
  return $this->back($healthy?'CDN HTTPS robots endpoint reachable. This does not verify cached image delivery or direct-origin TLS.':'CDN HTTPS health check failed.');
 }
}
