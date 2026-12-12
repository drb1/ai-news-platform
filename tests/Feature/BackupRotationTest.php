<?php
namespace Tests\Feature;

use App\Console\{BackupDestination,BackupRotation};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Storage};
use Tests\TestCase;

final class BackupRotationTest extends TestCase
{
 use RefreshDatabase;
 private const OLD='news-20261208T120000Z-0000000000000001.tar.age';
 private const NEW='news-20261212T120000Z-0000000000000002.tar.age';
 private const FAILED='news-20261210T120000Z-0000000000000003.tar.age';
 private const UNKNOWN='news-20261209T120000Z-0000000000000004.tar.age';
 private function setupDisk():void{
  config(['remote.mode'=>false,'filesystems.news_backup_destination'=>'s3','filesystems.disks.news_backups.bucket'=>'private','filesystems.disks.news_backups.key'=>'fake','filesystems.disks.news_backups.secret'=>'fake','filesystems.disks.news_backups.region'=>'auto']);
  Storage::fake('news_backups');
 }
 private function record(string $name,string $bytes,string $date,bool $verified,bool $restored=false):void{
  DB::table('hosting_backup_runs')->insert(['archive'=>$name,'sha256'=>hash('sha256',$bytes),'bytes'=>strlen($bytes),'offsite_verified'=>$verified,'captured_at'=>$date,'restore_verified_at'=>$restored?$date:null,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function test_latest_only_requires_restore_and_keeps_unknown_objects():void{
  $this->setupDisk();
  $disk=Storage::disk('news_backups');
  foreach([self::OLD=>'old',self::NEW=>'new',self::UNKNOWN=>'unknown'] as $name=>$data)$disk->put('backups/'.$name,$data);
  $this->record(self::OLD,'old','2026-12-08 12:00:00',true);
  $this->record(self::NEW,'new','2026-12-12 12:00:00',true);
  $this->record(self::FAILED,'failed','2026-12-10 12:00:00',false);
  $rotation=app(BackupRotation::class);$sha=hash('sha256','new');
  app(BackupDestination::class)->verify(self::NEW,3,$sha);
  $this->assertSame('restore_required',$rotation->pruneVerified(self::NEW,$sha,3,true)['status']);
  $disk->assertExists('backups/'.self::OLD);
  DB::table('hosting_backup_runs')->where('archive',self::NEW)->update(['restore_verified_at'=>now()]);
  $this->assertSame(1,$rotation->pruneVerified(self::NEW,$sha,3)['eligible']);
  $disk->assertExists('backups/'.self::OLD);
  $this->assertSame(1,$rotation->pruneVerified(self::NEW,$sha,3,true)['removed']);
  $disk->assertMissing('backups/'.self::OLD);
  $disk->assertExists('backups/'.self::NEW);
  $disk->assertExists('backups/'.self::UNKNOWN);
  $this->assertDatabaseHas('hosting_backup_runs',['archive'=>self::OLD,'offsite_verified'=>false]);
  $this->assertTrue($rotation->supersededLocal(self::NEW,self::FAILED,hash('sha256','failed')));
  $this->assertFalse($rotation->supersededLocal(self::NEW,self::FAILED,str_repeat('0',64)));
  $this->assertFalse($rotation->supersededLocal(self::NEW,self::NEW,$sha));
  $this->assertFalse($rotation->supersededLocal(self::NEW,'pre-migration.dump',$sha));
 }
 public function test_rotation_command_refuses_corrupt_remote_replacement():void{
  $this->setupDisk();
  $disk=Storage::disk('news_backups');
  $disk->put('backups/'.self::OLD,'old');$disk->put('backups/'.self::NEW,'bad');
  $this->record(self::OLD,'old','2026-12-08 12:00:00',true,true);
  $this->record(self::NEW,'new','2026-12-12 12:00:00',true);
  $this->artisan('news:backup-rotate',['--name'=>self::NEW,'--execute'=>true])->assertExitCode(1);
  $disk->assertExists('backups/'.self::OLD);
  $this->assertDatabaseHas('hosting_backup_runs',['archive'=>self::OLD,'offsite_verified'=>true]);
 }
 public function test_newer_record_prevents_rotation_around_old_backup():void{
  $this->setupDisk();
  $this->record(self::OLD,'old','2026-12-08 12:00:00',true,true);
  $this->record(self::NEW,'new','2026-12-12 12:00:00',false);
  Storage::disk('news_backups')->put('backups/'.self::OLD,'old');
  $this->expectExceptionMessage('newer or equally dated');
  app(BackupRotation::class)->pruneVerified(self::OLD,hash('sha256','old'),3,true);
 }

 public function test_generational_policy_keeps_daily_weekly_monthly_and_restore_tested_copies():void{
  $this->setupDisk();$disk=Storage::disk('news_backups');
  $dates=['2026-12-12','2026-12-11','2026-12-10','2026-12-09','2026-12-08','2026-12-07','2026-12-06','2026-12-05','2026-11-29','2026-11-28','2026-11-22','2026-10-31','2026-10-30','2026-09-01','2026-08-01'];
  $names=[];
  foreach($dates as $i=>$date){
   $name='news-'.str_replace('-','',$date).'T120000Z-'.sprintf('%016x',$i+1).'.tar.age';$names[$date]=$name;
   $this->record($name,$date,$date.' 12:00:00',true,$date==='2026-08-01');
   $disk->put('backups/'.$name,$date);
  }
  $new=$names['2026-12-12'];$sha=hash('sha256','2026-12-12');
  app(BackupDestination::class)->verify($new,10,$sha);
  $rotation=app(BackupRotation::class);
  $this->assertSame(4,$rotation->pruneVerified($new,$sha,10,false,true)['eligible']);
  $disk->assertExists('backups/'.$names['2026-12-05']);
  $this->assertSame(4,$rotation->pruneVerified($new,$sha,10,true,true)['removed']);
  foreach(['2026-12-12','2026-12-11','2026-12-10','2026-12-09','2026-12-08','2026-12-07','2026-12-06','2026-11-29','2026-11-22','2026-10-31','2026-08-01'] as $date){
   // 11 November/October/daily/protected points, all in distinct retained buckets.
   $disk->assertExists('backups/'.$names[$date]);
  }
  foreach(['2026-12-05','2026-11-28','2026-10-30','2026-09-01'] as $date)$disk->assertMissing('backups/'.$names[$date]);
 }
 public function test_generational_policy_requires_restore_tested_object_in_current_bucket():void{
  $this->setupDisk();$disk=Storage::disk('news_backups');
  $this->record(self::OLD,'old','2026-12-08 12:00:00',true,true);
  $this->record(self::NEW,'new','2026-12-12 12:00:00',true);
  $disk->put('backups/'.self::NEW,'new');
  $this->assertSame('restore_required',app(BackupRotation::class)->pruneVerified(self::NEW,hash('sha256','new'),3,true,true)['status']);
  $disk->assertExists('backups/'.self::NEW);
 }
 public function test_generational_policy_retains_two_copies_even_after_long_backup_gap():void{
  $this->setupDisk();$disk=Storage::disk('news_backups');
  $this->record(self::OLD,'old','2026-01-01 12:00:00',true);
  $this->record(self::NEW,'new','2026-12-12 12:00:00',true,true);
  $disk->put('backups/'.self::OLD,'old');$disk->put('backups/'.self::NEW,'new');
  $this->assertSame(0,app(BackupRotation::class)->pruneVerified(self::NEW,hash('sha256','new'),3,true,true)['removed']);
  $disk->assertExists('backups/'.self::OLD);
 }

}
