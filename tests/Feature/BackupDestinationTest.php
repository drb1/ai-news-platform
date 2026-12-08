<?php
namespace Tests\Feature;
use App\Console\BackupDestination;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class BackupDestinationTest extends TestCase{
 public function test_automatic_destination_and_explicit_override():void{
  config(['filesystems.news_backup_destination'=>'auto','filesystems.news_media'=>'local','filesystems.disks.news_backups.bucket'=>null]);
  $d=app(BackupDestination::class);$this->assertSame('local',$d->mode());
  config(['filesystems.disks.news_backups.bucket'=>'private','filesystems.disks.news_backups.key'=>'fake','filesystems.disks.news_backups.secret'=>'fake','filesystems.disks.news_backups.region'=>'us-east-1']);
  $this->assertSame('s3',$d->mode());
  config(['filesystems.news_backup_destination'=>'local']);$this->assertSame('local',$d->mode());
 }
 public function test_upload_verifies_checksum_and_does_not_overwrite_existing_archive():void{
  config(['filesystems.news_backup_destination'=>'s3','filesystems.disks.news_backups.bucket'=>'private','filesystems.disks.news_backups.key'=>'fake','filesystems.disks.news_backups.secret'=>'fake','filesystems.disks.news_backups.region'=>'us-east-1']);
  Storage::fake('news_backups');$d=app(BackupDestination::class);
  $name='news-20261204T120000Z-0123456789abcdef.tar.age';$bytes='encrypted archive';$stream=fopen('php://temp','w+b');fwrite($stream,$bytes);rewind($stream);
  try{
   $key=$d->upload($name,$stream,strlen($bytes),hash('sha256',$bytes));
   $this->assertSame($bytes,Storage::disk('news_backups')->get($key));
   rewind($stream);$this->expectExceptionMessage('checksum mismatch');
   $d->upload($name,$stream,strlen($bytes),str_repeat('0',64));
  }finally{fclose($stream);}
 }

 public function test_piped_archive_is_spooled_to_seekable_stream_before_s3_write():void{
  config(['filesystems.news_backup_destination'=>'s3','filesystems.disks.news_backups.bucket'=>'private','filesystems.disks.news_backups.key'=>'fake','filesystems.disks.news_backups.secret'=>'fake','filesystems.disks.news_backups.region'=>'us-east-1']);
  if(disk_free_space(sys_get_temp_dir())<15*1024*1024*1024+1024)$this->markTestSkipped('Backup staging requires 15 GiB disk reserve.');
  $bytes='encrypted piped archive';$name='news-20261208T143406Z-9212b961f25a2dcc.tar.age';$key='backups/'.$name;
  $disk=\Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
  Storage::shouldReceive('disk')->with('news_backups')->once()->andReturn($disk);
  $disk->shouldReceive('exists')->with($key)->once()->andReturn(false);
  $disk->shouldReceive('put')->withArgs(function($path,$stream)use($key,$bytes){
   $this->assertSame($key,$path);$this->assertTrue(stream_get_meta_data($stream)['seekable']);
   $this->assertSame($bytes,stream_get_contents($stream));return true;
  })->once()->andReturn(true);
  $disk->shouldReceive('size')->with($key)->once()->andReturn(strlen($bytes));
  $disk->shouldReceive('readStream')->with($key)->once()->andReturnUsing(function()use($bytes){$r=fopen('php://temp','w+b');fwrite($r,$bytes);rewind($r);return $r;});
  [$reader,$writer]=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
  fwrite($writer,$bytes);fclose($writer);
  try{
   $this->assertFalse(stream_get_meta_data($reader)['seekable']);
   $this->assertSame($key,app(BackupDestination::class)->upload($name,$reader,strlen($bytes),hash('sha256',$bytes)));
  }finally{fclose($reader);}
 }
 public function test_truncated_piped_archive_is_rejected_before_cloud_write():void{
  config(['filesystems.news_backup_destination'=>'s3','filesystems.disks.news_backups.bucket'=>'private','filesystems.disks.news_backups.key'=>'fake','filesystems.disks.news_backups.secret'=>'fake','filesystems.disks.news_backups.region'=>'us-east-1']);
  if(disk_free_space(sys_get_temp_dir())<15*1024*1024*1024+1024)$this->markTestSkipped('Backup staging requires 15 GiB disk reserve.');
  Storage::fake('news_backups');
  $name='news-20261208T143406Z-9212b961f25a2dcc.tar.age';
  [$reader,$writer]=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
  fwrite($writer,'short');fclose($writer);
  try{
   app(BackupDestination::class)->upload($name,$reader,10,hash('sha256','0123456789'));
   $this->fail('Expected truncated archive to be rejected.');
  }catch(\RuntimeException $e){
   $this->assertStringContainsString('Local archive size mismatch',$e->getMessage());
   Storage::disk('news_backups')->assertMissing('backups/'.$name);
  }finally{fclose($reader);}
 }
}
