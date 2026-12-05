<?php
namespace App\Hosting;
use App\Models\Website;
use App\Services\StorageInventory;

final class HostingUsage{
 public function read(Website $site):array{
  if($site->remote_server_id){
   $s=$site->remoteServer;$r=$s?->operation_report??[];$m=$s?->metrics??[];
   return ['mode'=>'remote','measured_at'=>$r['inventory_at']??null,'local_bytes'=>$r['local_bytes']??null,'object_bytes'=>$r['remote_bytes']??null,'health'=>$s?->last_seen_at&&$s->last_seen_at->gt(now()->subMinutes(15))?(!empty($m['database_healthy'])?'online':'database unhealthy'):'stale or unknown','warning_gib'=>null,'warning'=>null];
  }
  $s=app(StorageInventory::class)->snapshot($site->id);
  $local=($s['local']['complete']??false)?$s['local']['bytes']:null;
  $remote=match($s['remote']['status']??null){'complete'=>$s['remote']['bytes'],'not_configured'=>0,default=>null};
  $limit=$site->publisher_profile['storage_warning_gib']??null;
  $fresh=isset($s['measured_at'])&&strtotime($s['measured_at'])>=now()->subHours(2)->timestamp;
  return ['mode'=>'integrated','measured_at'=>$s['measured_at']??null,'local_bytes'=>$local,'object_bytes'=>$remote,'health'=>$site->active?'active':'inactive','warning_gib'=>$limit,'warning'=>$fresh&&$local!==null&&$remote!==null&&$limit!==null?($local+$remote)>=$limit*1073741824:null];
 }
}
