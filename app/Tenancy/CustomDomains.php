<?php
namespace App\Tenancy;

use App\Models\{CustomDomainConnection,Website};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** One custom domain per active managed website. Keep the original host until TLS is verified. */
final class CustomDomains{
 public function __construct(private CustomDomainDns $dns){}
 public static function enabled():bool{
  return !config('remote.mode')&&config('custom-domains.enabled')&&config('lnn.deployment_role')==='production'&&filter_var(config('custom-domains.ipv4'),FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)!==false;
 }
 private function requireEnabled():void{if(!self::enabled())throw new RuntimeException('Custom domain automation is not configured on this central server.');}
 private function lockWebsites():void{
  if(DB::getDriverName()==='pgsql')DB::statement('LOCK TABLE websites IN SHARE ROW EXCLUSIVE MODE');
 }
 private function allowedExternal(string $host):bool{
  $base=PlatformDomains::baseDomain();
  return PlatformDomains::validHost($host)&&filter_var($host,FILTER_VALIDATE_IP)===false&&!in_array($host,PlatformDomains::reservedHosts(),true)&&($base===''||($host!==$base&&!str_ends_with($host,'.'.$base)));
 }
 private function available(CustomDomainConnection $c):bool{
  foreach(array_filter([$c->hostname,$c->www_host,$c->previous_host]) as $host){
   if(Website::where('domain',$host)->where('id','<>',$c->website_id)->exists()||CustomDomainConnection::reservedByOther($host,(int)$c->website_id))return false;
  }
  return true;
 }
 private function eligible(Website $site):bool{
  return $site->active&&!$site->remote_server_id&&$site->organisation->licence?->isActive()===true;
 }
 public function request(Website $site,string $hostname,bool $www):CustomDomainConnection{
  $this->requireEnabled();
  $hostname=strtolower(trim($hostname));
  $alias=$www?'www.'.$hostname:null;
  if(!$this->allowedExternal($hostname)||str_starts_with($hostname,'www.')||($alias&&!$this->allowedExternal($alias)))throw new RuntimeException('Enter an external canonical hostname without www; optionally connect its www alias.');
  return DB::transaction(function()use($site,$hostname,$alias){
   $this->lockWebsites();$site=Website::lockForUpdate()->findOrFail($site->id);
   if(!$this->eligible($site)||!PlatformDomains::managed($site->domain))throw new RuntimeException('Start from an active platform-managed publisher with a valid licence.');
   if(CustomDomainConnection::where('website_id',$site->id)->exists())throw new RuntimeException('Remove the existing domain connection before requesting another.');
   $c=new CustomDomainConnection(['website_id'=>$site->id,'hostname'=>$hostname,'www_host'=>$alias,'previous_host'=>$site->domain,'token'=>bin2hex(random_bytes(24)),'status'=>'waiting_txt']);
   if(!$this->available($c))throw new RuntimeException('This domain or alias is already assigned.');
   $c->save();return $c;
  });
 }
 /** Network checks occur outside transactions; recheck the connection before persisting results. */
 private function dnsState(CustomDomainConnection $c):string{
  if(!$this->dns->owns($c->hostname,$c->token))return 'waiting_txt';
  $ip=(string)config('custom-domains.ipv4');
  if(!$this->dns->pointsHere($c->hostname,$ip)||($c->www_host&&!$this->dns->pointsHere($c->www_host,$ip)))return 'waiting_dns';
  return 'waiting_tls';
 }
 public function manifest():array{
  $this->requireEnabled();$rows=[];
  foreach(CustomDomainConnection::orderBy('id')->get() as $c){
   $site=$c->website;
   if(!$site||$site->remote_server_id||!$site->active)continue;
   if(!$this->allowedExternal($c->hostname)||($c->www_host&&!$this->allowedExternal($c->www_host))||!PlatformDomains::managed($c->previous_host)||!$this->available($c))continue;
   if($c->status==='active'){
    if($site->domain!==$c->hostname)continue;
   }else{
    if($site->domain!==$c->previous_host||!$this->eligible($site))continue;
    $status=$this->dnsState($c);
    $updated=CustomDomainConnection::whereKey($c->id)->where('token',$c->token)->where('status','<>','active')->update(['status'=>$status,'verified_at'=>$status==='waiting_txt'?null:($c->verified_at??now()),'checked_at'=>now()]);
    if(!$updated||$status!=='waiting_tls')continue;
    $c->status=$status;
   }
   $rows[]=['id'=>(int)$c->id,'hostname'=>$c->hostname,'www_host'=>$c->www_host,'token'=>$c->token,'status'=>$c->status];
  }
  return ['schema'=>1,'domains'=>$rows];
 }
 /** Only the trusted host reconciler calls this after strict local TLS probes. */
 public function promote(int $id,string $token):void{
  $this->requireEnabled();$before=CustomDomainConnection::findOrFail($id);
  if(!hash_equals($before->token,$token)||$before->status!=='waiting_tls'||$this->dnsState($before)!=='waiting_tls')throw new RuntimeException('Domain is not ready for promotion.');
  DB::transaction(function()use($before,$id,$token){
   $this->lockWebsites();$site=Website::lockForUpdate()->findOrFail($before->website_id);
   $c=CustomDomainConnection::lockForUpdate()->findOrFail($id);
   if(!hash_equals($c->token,$token)||$c->status!=='waiting_tls'||$site->domain!==$c->previous_host||!$this->eligible($site)||!$this->available($c))throw new RuntimeException('Domain or publisher changed; promotion refused.');
   $site->update(['domain'=>$c->hostname,'domain_token'=>$c->token,'domain_verified_at'=>now(),'search_indexing'=>false]);
   $c->update(['status'=>'active','tls_verified_at'=>now(),'checked_at'=>now()]);
  });
 }
 public function remove(Website $site):void{
  $this->requireEnabled();
  DB::transaction(function()use($site){
   $this->lockWebsites();$site=Website::lockForUpdate()->findOrFail($site->id);
   $c=CustomDomainConnection::where('website_id',$site->id)->lockForUpdate()->firstOrFail();
   if($site->remote_server_id||!PlatformDomains::managed($c->previous_host)||!$this->available($c)||!in_array($site->domain,[$c->hostname,$c->previous_host],true))throw new RuntimeException('Original managed domain is unavailable; contact the platform operator.');
   if($site->domain===$c->hostname)$site->update(['domain'=>$c->previous_host,'domain_token'=>bin2hex(random_bytes(24)),'domain_verified_at'=>now(),'search_indexing'=>false]);
   $c->delete();
  });
 }
}
