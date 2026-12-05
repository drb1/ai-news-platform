<?php
namespace App\Hosting;
use App\Models\{RemoteServer,Website};
use App\Services\ServerOverview;
use Illuminate\Support\Facades\DB;

final class HostingHealth{
 private function record(string $scope,string $code,bool $problem,string $severity,string $message):void{
  DB::transaction(function()use($scope,$code,$problem,$severity,$message){
   $q=DB::table('hosting_alerts')->where('scope',$scope)->where('code',$code);$old=$q->lockForUpdate()->first();
   if(!$problem){if($old&&!$old->resolved_at)$q->update(['resolved_at'=>now(),'updated_at'=>now()]);return;}
   $data=['severity'=>$severity,'message'=>$message,'last_seen_at'=>now(),'resolved_at'=>null,'updated_at'=>now()];
   if(!$old)DB::table('hosting_alerts')->insert($data+['scope'=>$scope,'code'=>$code,'first_seen_at'=>now(),'created_at'=>now()]);
   else $q->update($data+($old->resolved_at?['first_seen_at'=>now()]:[]));
  },3);
 }
 public function scan():void{
  if(config('remote.mode'))return;
  $m=app(ServerOverview::class)->read();
  $this->record('central','disk',isset($m['disk']['free'])&&$m['disk']['free']<$m['disk']['reserve'],'critical','Central disk below the safety reserve.');
  $this->record('central','database',!($m['database']['healthy']??false),'critical','Central database health check failed.');
  $this->record('central','queue',($m['queue']['failed']??0)>0,'warning','Failed queue jobs require review.');
  foreach(RemoteServer::where('enabled',true)->whereHas('website')->lazyById(100) as $server){
   $scope='remote:'.$server->id;$metrics=$server->metrics??[];$stale=!$server->last_seen_at||$server->last_seen_at->lt(now()->subMinutes(15));
   $this->record($scope,'heartbeat',$stale,'critical','Remote heartbeat absent or older than 15 minutes.');
   // A missing heartbeat never resolves previously observed failures.
   if(!$stale){
    $this->record($scope,'database',!($metrics['database_healthy']??false),'critical','Remote database health check failed.');
    $this->record($scope,'disk',isset($metrics['disk_free'])&&$metrics['disk_free']<15*1073741824,'warning','Remote disk below 15 GiB.');
   }
  }
  foreach(Website::where('active',true)->whereNull('remote_server_id')->lazyById(100) as $site){
   $u=app(HostingUsage::class)->read($site);
   if($u['warning']!==null)$this->record('publisher:'.$site->id,'storage',$u['warning'],'warning','Publisher media storage warning threshold reached.');
  }
 }
}
