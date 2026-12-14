<?php
namespace App\Import;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;

/** Read-only, tenant-scoped progress snapshots. Credentials and payloads are never exposed. */
final class BulkMigrationMonitor{
 public static function key(string $sourceId,string $prefix):string{return hash('sha256',$sourceId.'|'.$prefix);}
 public static function directory():string{return 'sites/'.app(CurrentSite::class)->id().'/imports';}
 public static function path(string $key):string{
  if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \InvalidArgumentException('Invalid migration key.');
  return Storage::disk('local')->path(self::directory().'/bulk-'.$key.'.json');
 }
 public static function batchReport(string $key,int $round,int $last):string{
  return self::path($key).'.round-'.max(1,$round).'.batch-'.max(1,$last).'.report';
 }
 public static function batchReports(string $key):\Generator{
  foreach(glob(self::path($key).'.round-*.batch-*.report')?:[] as $path){
   $report=json_decode(file_get_contents($path),true);
   if(is_array($report))yield $report;
  }
 }
 public static function read(string $key,bool $details=false):?array{
  $path=self::path($key);if(!is_file($path))return null;
  $raw=file_get_contents($path);if($raw===false)return null;
  $state=json_decode($raw,true);if(!is_array($state))return null;
  $blocked=$state['blocked_preview']??null;
  $state=array_intersect_key($state,array_flip(['source_id','prefix','adapter','status','round','through','after','total','processed','imported','skipped','review','pending','next','retries','updated_at','error','compare','production_incremental','resilient','audit','only_id','quarantined','held','missing_media']));
  if($details&&is_array($blocked))$state['blocked_preview']=$blocked;
  $state['key']=$key;$state['status']=$state['status']??(($state['after']??0)>=($state['through']??0)&&empty($state['pending'])?'completed':'paused');
  if(in_array($state['status'],['running','retrying'],true)){
   $lock=@fopen($path.'.lock','r+');
   if($lock){if(flock($lock,LOCK_EX|LOCK_NB)){$state['status']='interrupted';flock($lock,LOCK_UN);}fclose($lock);}
  }
  return $state;
 }
 public static function all():array{
  $states=[];$directory=Storage::disk('local')->path(self::directory());
  foreach(glob($directory.'/bulk-*.json')?:[] as $file){
   if(!preg_match('/^bulk-([a-f0-9]{64})\.json$/D',basename($file),$m))continue;
   if($state=self::read($m[1]))$states[]=$state;
  }
  usort($states,fn($a,$b)=>strcmp($b['updated_at']??'',$a['updated_at']??''));
  return array_slice($states,0,100);
 }
}
