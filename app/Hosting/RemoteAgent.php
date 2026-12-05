<?php
namespace App\Hosting;

use App\Editorial\PublisherBranding;
use App\Models\{Organisation,Website,Plan,Licence,Category};
use App\Services\ServerOverview;
use App\Tenancy\{CurrentSite,PlatformDomains};
use Illuminate\Support\Facades\{DB,Http,Storage,Cache};

final class RemoteAgent{
 public function sync(bool $initialize=false):void{
  if(!config('remote.mode'))throw new \RuntimeException('Remote installation mode is not enabled.');
  $domain=(string)config('remote.domain');$url=rtrim((string)config('remote.control_url'),'/');$parts=parse_url($url);
  if(!PlatformDomains::validHost($domain)||in_array($domain,PlatformDomains::reservedHosts(),true)||!is_array($parts)||($parts['scheme']??'')!=='https'||!PlatformDomains::validHost((string)($parts['host']??''))||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!empty($parts['path']))throw new \RuntimeException('Configure an exact HTTPS control-plane origin and publisher domain.');
  $lock=Cache::lock('remote-installation:sync',120);
  if(!$lock->get())throw new \RuntimeException('Another licence sync is running.');
  try{
   $local=Website::where('domain',$domain)->whereNull('remote_server_id')->first();
   if(!$local&&!$initialize)throw new \RuntimeException('Run platform:remote-sync --initialize for a fresh installation first.');
   if(Website::count()!==($local?1:0))throw new \RuntimeException('Remote mode requires a dedicated single-publisher database. No existing websites were changed.');
   $nonce=bin2hex(random_bytes(32));$m=app(ServerOverview::class)->read();$ops=app(RemoteOperations::class);$report=$ops->report();$report['applied_revision']=$ops->appliedRevision();
   if($local&&($inventory=app(\App\Services\StorageInventory::class)->snapshot($local->id))){$report['inventory_at']=$inventory['measured_at'];$report['local_bytes']=$inventory['local']['complete']?$inventory['local']['bytes']:null;$report['remote_bytes']=$inventory['remote']['status']==='complete'?$inventory['remote']['bytes']:null;}
   $response=Http::acceptJson()->withToken((string)config('remote.token'))->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false])->post($url.'/platform-admin/remote-heartbeat',[
    'domain'=>$domain,'nonce'=>$nonce,'version'=>substr((string)config('remote.version'),0,100),'report'=>$report,
    'metrics'=>['disk_total'=>$m['disk']['total'],'disk_free'=>$m['disk']['free'],'memory_current'=>$m['memory']['container_current'],'memory_limit'=>$m['memory']['container_limit'],'database_healthy'=>$m['database']['healthy'],'queue_pending'=>$m['queue']['pending']]
   ]);
   if(!$response->successful())throw new \RuntimeException('Control plane refused check-in (HTTP '.$response->status().').');
   $envelope=$response->json();if(!is_array($envelope))throw new \RuntimeException('Invalid control plane response.');
   $lease=app(RemoteLease::class);$d=$lease->verify($envelope,$nonce);
   if(!$local&&($d['active']??false)!==true)throw new \RuntimeException('An active licence is required to initialize.');
   DB::transaction(function()use($d,$domain,$local){
    if(!$local){
     if(Website::count()!==0||Organisation::count()!==0)throw new \RuntimeException('Initialization requires a fresh publisher database.');
     $org=Organisation::create(['name'=>$d['name'],'slug'=>$d['slug']]);
     $local=Website::create(['organisation_id'=>$org->id,'name'=>$d['name'],'domain'=>$domain,'active'=>false]);
     app(CurrentSite::class)->run($local,fn()=>Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']));
     $written=null;app(PublisherBranding::class)->apply($local,['primary_color'=>$d['primary_color'],'secondary_color'=>$d['secondary_color']],null,0,$written);
    }
    $org=Organisation::lockForUpdate()->findOrFail($local->organisation_id);
    $plan=Plan::updateOrCreate(['code'=>'remote-installation'],['name'=>'Central licence','features'=>$d['features'],'website_limit'=>1,'editor_limit'=>max(1,(int)$d['editor_limit']),'active'=>true]);
    $lic=Licence::where('organisation_id',$org->id)->first();
    $values=['plan_id'=>$plan->id,'kind'=>$d['kind'],'status'=>$d['active']?'active':'suspended','starts_at'=>$lic?->starts_at??now(),'ends_at'=>$d['ends_at'],'updates_until'=>$d['updates_until']];
    if($lic){$lic->update($values);if(($d['ai_mode']??null)==='gateway')$lic->update(['ai_mode'=>'gateway']);elseif(in_array($lic->ai_mode,['platform','gateway'],true))$lic->update(['ai_mode'=>'disabled']);}
    else Licence::create($values+['organisation_id'=>$org->id,'ai_mode'=>($d['ai_mode']??null)==='gateway'?'gateway':'disabled']);
   });
   $disk=Storage::disk('local');$tmp=RemoteLease::PATH.'.'.bin2hex(random_bytes(8)).'.tmp';
   try{if(!$disk->put($tmp,json_encode($envelope,JSON_THROW_ON_ERROR))||!$disk->move($tmp,RemoteLease::PATH))throw new \RuntimeException('Unable to persist signed lease.');}
   finally{if($disk->exists($tmp))$disk->delete($tmp);}
   if(($d['config_revision']??0)>$ops->appliedRevision()&&($d['active']??false)===true){
    if($initialize&&!empty($d['config']['logo_sha256'])&&empty($d['config']['owner_email'])&&!\App\Models\User::where('role','platform_admin')->exists())return; // apply after local operator creation
    $logo=null;if(!empty($d['config']['logo_sha256'])){$res=Http::withToken((string)config('remote.token'))->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])->get($url.'/platform-admin/remote-logo',['revision'=>$d['config_revision']]);if(!$res->successful()||strlen($res->body())>5*1024*1024)throw new \RuntimeException('Remote logo unavailable.');$logo=$res->body();}
    $ops->apply(Website::where('domain',$domain)->firstOrFail(),$d,$logo);
   }
  }finally{$lock->release();}
 }
}
