<?php
namespace App\Services;

use Illuminate\Support\Facades\{Cache,DB,Storage,Schema};
use App\Console\BackupDestination;

/** Container-visible metrics only; no Docker socket, shell, secrets or host mounts. */
final class ServerOverview{
 private function number(string $file):?int{
  if(!is_readable($file))return null;$value=trim((string)@file_get_contents($file));
  return ctype_digit($value)&&(float)$value<=PHP_INT_MAX?(int)$value:null;
 }
 public function read():array{
  return Cache::remember('platform:server:overview:v1',10,function(){
   $root=Storage::disk('local')->path('');
   $total=@disk_total_space($root);$free=@disk_free_space($root);
   $mem=[];$raw=@file_get_contents('/proc/meminfo');
   if(is_string($raw)&&preg_match_all('/^(MemTotal|MemAvailable):\s+(\d+)\s+kB$/m',$raw,$matches,PREG_SET_ORDER))foreach($matches as $row)$mem[$row[1]]=(int)$row[2]*1024;
   $current=$this->number('/sys/fs/cgroup/memory.current')??$this->number('/sys/fs/cgroup/memory/memory.usage_in_bytes');
   $limit=$this->number('/sys/fs/cgroup/memory.max')??$this->number('/sys/fs/cgroup/memory/memory.limit_in_bytes');
   if($limit!==null&&$limit>1e15)$limit=null;
   $load=function_exists('sys_getloadavg')?sys_getloadavg():false;
   $db=['driver'=>config('database.default'),'healthy'=>false,'bytes'=>null,'latency_ms'=>null];
   $queue=['pending'=>null,'reserved'=>null,'failed'=>null];$migrations=null;
   try{
    $start=microtime(true);DB::selectOne('SELECT 1 AS ok');$db['latency_ms']=(int)round((microtime(true)-$start)*1000);$db['healthy']=true;
    if(DB::getDriverName()==='pgsql'){try{$db['bytes']=(int)DB::selectOne('SELECT pg_database_size(current_database()) AS bytes')->bytes;}catch(\Throwable){}}
    elseif(DB::getDriverName()==='sqlite'){$file=DB::connection()->getDatabaseName();if(is_file($file))$db['bytes']=filesize($file);}
    if(config('queue.default')==='database'&&Schema::hasTable('jobs')){
     $queue['pending']=DB::table('jobs')->whereNull('reserved_at')->count();$queue['reserved']=DB::table('jobs')->whereNotNull('reserved_at')->count();
    }
    if(Schema::hasTable('failed_jobs'))$queue['failed']=DB::table('failed_jobs')->count();
    if(Schema::hasTable('wordpress_transfers'))$migrations=DB::table('wordpress_transfers')->whereIn('status',['created','preflight','awaiting_approval','importing'])->count();
   }catch(\Throwable){}
   $backup='not_configured';try{$backup=app(BackupDestination::class)->mode();}catch(\Throwable){}
   return ['measured_at'=>now()->toIso8601String(),'disk'=>['total'=>$total===false?null:(int)$total,'free'=>$free===false?null:(int)$free,'reserve'=>15360*1048576],
    'memory'=>['container_current'=>$current,'container_limit'=>$limit,'visible_total'=>$mem['MemTotal']??null,'visible_available'=>$mem['MemAvailable']??null],
    'load'=>$load===false?null:$load,'database'=>$db,'queue'=>$queue,'active_transfers'=>$migrations,'media_backend'=>config('filesystems.news_media'),'object_configured'=>(bool)config('filesystems.disks.news_objects.bucket'),'backup_destination'=>$backup];
  });
 }
}
