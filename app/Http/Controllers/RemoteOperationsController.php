<?php
namespace App\Http\Controllers;
use App\Models\{RemoteServer,RemoteRelease,PlatformAudit,MediaAsset};
use App\Hosting\RemoteOperations;
use App\Editorial\{PublisherBranding,MediaObjects};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Auth};
use Illuminate\Validation\ValidationException;

final class RemoteOperationsController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,$model,array $details=[]):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>class_basename($model),'subject_id'=>$model->id,'details'=>$details]);}
 public function release(Request $r){
  $this->central();$d=$r->validate(['version'=>'required|string|max:100|regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D|unique:remote_releases,version','image'=>'required|string|max:255|unique:remote_releases,image','rollback_safe'=>'nullable|boolean','confirmed'=>'accepted']);
  if(!RemoteOperations::validImage($d['image']))throw ValidationException::withMessages(['image'=>'Use a digest-pinned image in the configured trusted registry repository.']);
  DB::transaction(function()use($d){$rel=RemoteRelease::create(['version'=>$d['version'],'image'=>$d['image'],'rollback_safe'=>(bool)($d['rollback_safe']??false)]);$this->audit('remote_release.registered',$rel);});
  return back()->with('notice','Release registered. Assign it explicitly to a remote server.');
 }
 public function assign(Request $r,RemoteServer $server){
  $this->central();$d=$r->validate(['release_id'=>'required|integer|exists:remote_releases,id','confirm'=>'accepted']);
  DB::transaction(function()use($d,$server){
   $s=RemoteServer::lockForUpdate()->findOrFail($server->id);$rel=RemoteRelease::where('available',true)->findOrFail($d['release_id']);$lic=$s->website?->organisation->licence;
   if(!$s->enabled||!$lic?->isActive()||($lic->updates_until&&$rel->created_at->gt($lic->updates_until)))throw ValidationException::withMessages(['release_id'=>'An active licence with update eligibility is required.']);
   $s->update(['desired_release_id'=>$rel->id]);$this->audit('remote_release.assigned',$s,['release_id'=>$rel->id]);
  });return back()->with('notice','Signed desired release queued. The remote operator or opted-in deployment runner applies it after backup checks.');
 }
 public function configure(Request $r,RemoteServer $server){
  $this->central();$d=$r->validate(PublisherBranding::rules()+['owner_name'=>'nullable|required_with:owner_email|string|max:255','owner_email'=>'nullable|required_with:owner_name|email|max:254','confirm'=>'accepted']);
  $written=null;$site=null;
  try{DB::transaction(function()use($server,$d,$r,&$written,&$site){
   $s=RemoteServer::lockForUpdate()->findOrFail($server->id);$site=$s->website()->firstOrFail();
   $brand=app(PublisherBranding::class);$brand->apply($site,$d,$r->file('logo_upload'),Auth::guard('platform')->id(),$written);
   $config=array_filter(array_intersect_key($d,array_flip(['primary_color','secondary_color','remove_logo','owner_name','owner_email'])),fn($v)=>$v!==null&&$v!=='');
   // Keep unapplied prior settings when a new revision changes only one field.
   $pending=$s->operation_revision>(int)($s->operation_report['applied_revision']??0)?($s->desired_config??[]):[];
   $config=array_replace($pending,$config);
   if($written)unset($config['remove_logo']);
   if(!empty($config['remove_logo']))unset($config['logo_sha256']);
   if($written)$config['logo_sha256']=app(CurrentSite::class)->run($site,fn()=>MediaObjects::withFile($written,fn($path)=>hash_file('sha256',$path)));
   $s->update(['desired_config'=>$config,'operation_revision'=>$s->operation_revision+1]);$this->audit('remote_server.configuration_queued',$s,['revision'=>$s->operation_revision,'fields'=>array_keys($config)]);
  });}catch(\Throwable $e){app(PublisherBranding::class)->cleanup($site,$written);throw $e;}
  return back()->with('notice','Configuration queued. The remote agent applies the signed revision; an existing different owner is never overwritten.');
 }
 public function relocate(Request $r,\App\Models\Organisation $organisation,int $website){
  $this->central();$d=$r->validate(['remote_server_id'=>'required|integer|exists:remote_servers,id','domain'=>'required|string|max:253','manifest_sha'=>'required|regex:/^[a-f0-9]{64}$/D','confirm'=>'accepted']);
  DB::transaction(function()use($d,$organisation,$website){
   $s=RemoteServer::lockForUpdate()->findOrFail($d['remote_server_id']);$org=\App\Models\Organisation::lockForUpdate()->findOrFail($organisation->id);$site=$org->websites()->lockForUpdate()->findOrFail($website);
   if(!$s->enabled||$s->website()->exists()||$site->remote_server_id||$site->active||$site->domain!==$d['domain']||$org->websites()->count()!==1)throw ValidationException::withMessages(['remote_server_id'=>'Require an inactive local single-site publisher, exact domain and unused enabled destination.']);
   if(DB::table('wordpress_transfers')->where('website_id',$site->id)->whereIn('status',['created','preflight','awaiting_approval','importing'])->exists()||DB::table('wordpress_imports')->where('website_id',$site->id)->whereIn('status',['ready','running'])->exists()||DB::table('ai_usages')->where('website_id',$site->id)->whereIn('status',['queued','started'])->exists())throw ValidationException::withMessages(['remote_server_id'=>'Finish active work before relocating.']);
   $contract=DB::table('hosting_contracts')->where('publisher_site_id',$site->id)->lockForUpdate()->first();
   if($contract)\App\Hosting\HostingAutopay::invalidateService('shared',$contract->id);
   $site->update(['remote_server_id'=>$s->id]);$this->audit('website.relocated',$site,['remote_server_id'=>$s->id,'manifest_sha256'=>$d['manifest_sha'],'operator_attested_restore'=>true]);
  });
  return back()->with('notice','Remote assignment saved; original source data retained and inactive. Sync the destination licence, verify DNS/TLS and activate only after reconciliation.');
 }
 public function logo(Request $r){
  $this->central();abort_unless($r->isSecure(),403);
  abort_unless(preg_match('/^([a-f0-9-]{36})\.([a-f0-9]{64})$/D',$r->bearerToken()??'',$m),401);
  $s=RemoteServer::where('installation_id',$m[1])->first();
  abort_unless($s&&$s->enabled&&hash_equals($s->token_hash,hash('sha256',$m[2])),401);
  $site=$s->website;abort_unless($site&&$site->organisation->licence?->isActive()&&(int)$r->query('revision')===$s->operation_revision&&!empty($s->desired_config['logo_sha256']),404);
  return app(CurrentSite::class)->run($site,function()use($site,$s){
   $design=app(PublisherBranding::class)->settings($site);$asset=MediaAsset::findOrFail($design['logo_id']);
   return MediaObjects::withFile($asset->path,function($path)use($s){
    abort_unless(is_file($path)&&filesize($path)<=5*1024*1024&&hash_equals($s->desired_config['logo_sha256'],hash_file('sha256',$path)),409);
    return response(file_get_contents($path),200,['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store']);
   });
  });
 }
}
