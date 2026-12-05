<?php
namespace App\Http\Controllers;

use App\Hosting\RemoteLease;
use App\Models\{RemoteServer,PlatformAudit};
use App\Editorial\PublisherBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;

final class RemoteServerController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(RemoteServer $server,string $action):void{
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'RemoteServer','subject_id'=>$server->id,'details'=>[]]);
 }
 private function page(?string $token=null){
  $key=null;try{$key=app(RemoteLease::class)->publicKey();}catch(\Throwable){}
  return response()->view('platform.remote-servers',['servers'=>RemoteServer::with('website.organisation','desiredRelease')->latest('id')->paginate(25),'token'=>$token,'publicKey'=>$key,'releases'=>\App\Models\RemoteRelease::where('available',true)->latest('id')->get()])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function index(){$this->central();return $this->page();}
 public function create(Request $r){
  $this->central();$d=$r->validate(['name'=>'required|string|max:150']);
  try{app(RemoteLease::class)->publicKey();}catch(\Throwable){return back()->withErrors(['name'=>'Configure the central Ed25519 signing key first.']);}
  $secret=bin2hex(random_bytes(32));$server=DB::transaction(function()use($d,$secret){
   $s=RemoteServer::create($d+['installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256',$secret)]);$this->audit($s,'remote_server.created');return $s;
  });
  return $this->page($server->installation_id.'.'.$secret);
 }
 public function rotate(RemoteServer $server){
  $this->central();$secret=bin2hex(random_bytes(32));
  DB::transaction(function()use($server,$secret){$s=RemoteServer::lockForUpdate()->findOrFail($server->id);$s->update(['token_hash'=>hash('sha256',$secret)]);$this->audit($s,'remote_server.token_rotated');});
  return $this->page($server->installation_id.'.'.$secret);
 }
 public function status(Request $r,RemoteServer $server){
  $this->central();$d=$r->validate(['enabled'=>'required|boolean']);
  DB::transaction(function()use($server,$d){$s=RemoteServer::lockForUpdate()->findOrFail($server->id);$s->update($d);$this->audit($s,'remote_server.status_updated');});
  return back()->with('notice','Server status saved. The next successful check-in receives the updated entitlement.');
 }
 public function heartbeat(Request $r,RemoteLease $lease){
  $this->central();
  abort_unless($r->isSecure(),403,'HTTPS required.');
  abort_if(strlen($r->getContent())>16384,413);
  $token=$r->bearerToken()??'';
  abort_unless(preg_match('/^([a-f0-9-]{36})\.([a-f0-9]{64})$/D',$token,$m),401);
  $d=$r->validate(['domain'=>'required|string|max:253','nonce'=>'required|string|regex:/^[a-f0-9]{64}$/D','version'=>'required|string|max:100','metrics'=>'required|array','metrics.disk_total'=>'nullable|integer|min:0','metrics.disk_free'=>'nullable|integer|min:0','metrics.memory_current'=>'nullable|integer|min:0','metrics.memory_limit'=>'nullable|integer|min:0','metrics.database_healthy'=>'required|boolean','metrics.queue_pending'=>'nullable|integer|min:0','report'=>'nullable|array','report.applied_revision'=>'nullable|integer|min:0','report.deployed_image'=>'nullable|string|max:255','report.deployment_status'=>'nullable|in:applied,failed,rolled_back','report.backup_sha256'=>'nullable|regex:/^[a-f0-9]{64}$/D','report.backup_verified_at'=>'nullable|date','report.local_bytes'=>'nullable|integer|min:0','report.remote_bytes'=>'nullable|integer|min:0','report.inventory_at'=>'nullable|date']);
  return DB::transaction(function()use($m,$d,$lease){
   $s=RemoteServer::where('installation_id',$m[1])->lockForUpdate()->first();
   abort_unless($s&&hash_equals($s->token_hash,hash('sha256',$m[2])),401);
   $site=$s->website()->first();abort_unless($site&&$site->domain===$d['domain'],403,'Publisher domain is not assigned to this installation.');
   $org=$site->organisation;$lic=$org->licence()->with('plan')->firstOrFail();$brand=app(PublisherBranding::class)->settings($site);
   $metrics=array_intersect_key($d['metrics'],array_flip(['disk_total','disk_free','memory_current','memory_limit','database_healthy','queue_pending']));
   $report=array_intersect_key($d['report']??[],array_flip(['applied_revision','deployed_image','deployment_status','backup_sha256','backup_verified_at','local_bytes','remote_bytes','inventory_at']));
   $s->update(['last_seen_at'=>now(),'version'=>$d['version'],'metrics'=>$metrics,'operation_report'=>$report]);
   $claims=['schema'=>1,'installation_id'=>$s->installation_id,'domain'=>$site->domain,'name'=>$site->name,'slug'=>$org->slug,'nonce'=>$d['nonce'],'issued_at'=>now()->timestamp,'expires_at'=>now()->addDays(7)->timestamp,
    'active'=>$s->enabled&&$lic->isActive(),'ai_mode'=>$lic->ai_mode==='gateway'?'gateway':'disabled','kind'=>$lic->kind,'ends_at'=>$lic->ends_at?->toIso8601String(),'updates_until'=>$lic->updates_until?->toIso8601String(),'features'=>$lic->plan->features??[],'editor_limit'=>$lic->plan->editor_limit,
    'primary_color'=>$brand['accent'],'secondary_color'=>$brand['header'],'config_revision'=>$s->operation_revision,'config'=>$s->desired_config??[],'release'=>app(\App\Hosting\RemoteOperations::class)->desired($s,$s->enabled&&$lic->isActive(),$lic->updates_until?->toIso8601String())];
   return response()->json($lease->sign($claims))->header('Cache-Control','private, no-store');
  });
 }
}
