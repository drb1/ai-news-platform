<?php
namespace App\Console;

use Illuminate\Support\Facades\{DB,Storage,Log};
use RuntimeException;

/** Explicit single- or multi-generation retention, scoped to recorded archives in the configured private bucket.
 * The caller must have just verified the replacement's complete remote digest.
 */
final class BackupRotation
{
 public static function validName(string $name):bool{
  return preg_match('/^news-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.tar\.age$/D',$name)===1;
 }
 private function ledger(){return DB::table('hosting_backup_runs');}
 private function anchor(string $name,string $sha,int $size):object{
  if(config('remote.mode')||!self::validName($name)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||$size<1)
   throw new RuntimeException('Central verified backup required.');
  $row=$this->ledger()->where('archive',$name)->where('offsite_verified',true)->first();
  if(!$row||!hash_equals($row->sha256,$sha)||(int)$row->bytes!==$size)
   throw new RuntimeException('Replacement backup does not match the verification ledger.');
  if($this->ledger()->where('archive','!=',$name)->where('captured_at','>=',$row->captured_at)->exists())
   throw new RuntimeException('A newer or equally dated backup is recorded; retention refused.');
  return $row;
 }
 public function recorded(string $name):object{
  if(config('remote.mode')||!self::validName($name))throw new RuntimeException('Invalid central archive.');
  $row=$this->ledger()->where('archive',$name)->where('offsite_verified',true)->first();
  if(!$row)throw new RuntimeException('Verified backup record required.');
  return $row;
 }
 private function assertRemote($disk,object $anchor):void{
  $key='backups/'.$anchor->archive;
  if(!$disk->exists($key)||$disk->size($key)!==(int)$anchor->bytes)
   throw new RuntimeException('Replacement archive no longer matches remote metadata.');
 }
 public function pruneVerified(string $name,string $sha,int $size,bool $execute=false,bool $generational=false):array{
  $anchor=$this->anchor($name,$sha,$size);
  // The first rotation is deliberately gated on an actual isolated restore rehearsal.
  if(!$this->ledger()->whereNotNull('restore_verified_at')->exists())return ['status'=>'restore_required','eligible'=>0,'removed'=>0];
  if(app(BackupDestination::class)->mode()!=='s3')throw new RuntimeException('S3 backup destination required.');
  $disk=Storage::disk('news_backups');$this->assertRemote($disk,$anchor);
  $candidates=[];
  foreach($this->ledger()->where('captured_at','<',$anchor->captured_at)->where('offsite_verified',true)->orderBy('captured_at')->cursor() as $row){
   if(!self::validName($row->archive))continue;
   $key='backups/'.$row->archive;
   // Legacy records may refer to another provider/bucket. Never delete unrecorded objects.
   if(!$disk->exists($key))continue;
   if($disk->size($key)!==(int)$row->bytes)throw new RuntimeException('An older archive differs from its ledger; retention stopped.');
   $candidates[]=$row;
  }
  if($generational){
   // Only count available, verified copies in the currently configured bucket.
   $available=array_merge([$anchor],array_reverse($candidates));
   $protected=BackupGenerations::protected($available);
   if($protected===null)return ['status'=>'restore_required','eligible'=>0,'removed'=>0];
   $candidates=array_values(array_filter($candidates,fn($row)=>!isset($protected[$row->archive])));
   // Recheck retained objects before pruning; never count absent copies.
   foreach($available as $row)if(isset($protected[$row->archive]))$this->assertRemote($disk,$row);
  }
  if(!$execute)return ['status'=>'preview','eligible'=>count($candidates),'removed'=>0];
  $removed=0;
  foreach($candidates as $row){
   // Recheck the verified replacement and its order before every destructive operation.
   $this->anchor($name,$sha,$size);$this->assertRemote($disk,$anchor);
   if($generational)foreach($available as $retained)if(isset($protected[$retained->archive]))$this->assertRemote($disk,$retained);
   $this->assertRemote($disk,$row);
   $key='backups/'.$row->archive;
   if(!$disk->delete($key)||$disk->exists($key))throw new RuntimeException('Previous backup deletion not confirmed.');
   $this->ledger()->where('id',$row->id)->where('sha256',$row->sha256)->update(['offsite_verified'=>false,'updated_at'=>now()]);
   Log::info('Superseded off-site backup pruned',['archive'=>$row->archive,'replacement'=>$name]);
   $removed++;
  }
  return ['status'=>'complete','eligible'=>count($candidates),'removed'=>$removed];
 }
 /** Local cleanup may include failed uploads, but only exact older recorded files
  * after a verified replacement and the restore gate. No database dumps are eligible.
  */
 public function supersededLocal(string $replacement,string $name,string $sha):bool{
  if(!self::validName($name)||!preg_match('/^[a-f0-9]{64}$/D',$sha))return false;
  $row=$this->recorded($replacement);
  $anchor=$this->anchor($replacement,$row->sha256,(int)$row->bytes);
  if(!$this->ledger()->whereNotNull('restore_verified_at')->exists()||app(BackupDestination::class)->mode()!=='s3')return false;
  $this->assertRemote(Storage::disk('news_backups'),$anchor);
  return $this->ledger()->where('archive',$name)->where('sha256',$sha)->where('captured_at','<',$anchor->captured_at)->exists();
 }
}
