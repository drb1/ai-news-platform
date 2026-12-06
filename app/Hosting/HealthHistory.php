<?php
namespace App\Hosting;
use App\Models\RemoteServer;
use App\Services\ServerOverview;
use Illuminate\Support\Facades\DB;
final class HealthHistory{
 public function capture():void{
  if(config('remote.mode'))return;
  $stamp=now('UTC')->startOfHour();$stamp->minute((int)(floor(now('UTC')->minute/15)*15));
  $m=app(ServerOverview::class)->read();
  $this->sample('central',$stamp,['database_healthy'=>$m['database']['healthy'],'disk_free'=>$m['disk']['free'],'disk_total'=>$m['disk']['total'],'memory_current'=>$m['memory']['container_current'],'memory_limit'=>$m['memory']['container_limit'],'queue_pending'=>$m['queue']['pending'],'queue_failed'=>$m['queue']['failed']]);
  foreach(RemoteServer::where('enabled',true)->whereHas('website')->lazyById(100) as $r){
   $fresh=$r->last_seen_at&&$r->last_seen_at->gt(now()->subMinutes(15));$d=$fresh?($r->metrics??[]):[];
   $this->sample('remote:'.$r->id,$stamp,['heartbeat_fresh'=>(bool)$fresh,'database_healthy'=>$d['database_healthy']??null,'disk_free'=>$d['disk_free']??null,'disk_total'=>$d['disk_total']??null,'memory_current'=>$d['memory_current']??null,'memory_limit'=>$d['memory_limit']??null,'queue_pending'=>$d['queue_pending']??null]);
  }
  // Bounded retention batches; indexes keep this off the critical HTTP path.
  $ids=DB::table('hosting_health_samples')->where('sampled_at','<',now()->subDays(30))->orderBy('id')->limit(5000)->pluck('id');
  if($ids->isNotEmpty())DB::table('hosting_health_samples')->whereIn('id',$ids)->delete();
 }
 private function sample(string $scope,$stamp,array $data):void{DB::table('hosting_health_samples')->insertOrIgnore(['scope'=>$scope,'sampled_at'=>$stamp]+$data);}
}
