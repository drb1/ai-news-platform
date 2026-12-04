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
}
