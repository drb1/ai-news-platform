<?php
namespace Tests\Feature;

use App\Console\BoundedBackupMultipart;
use Tests\TestCase;

final class BoundedBackupMultipartTest extends TestCase
{
 private function enoughSpace():void{
  if(disk_free_space(sys_get_temp_dir())<BoundedBackupMultipart::RESERVE_BYTES+12*1024*1024)$this->markTestSkipped('Backup staging requires 15 GiB disk reserve.');
 }
 public function test_parts_are_seekable_bounded_and_completed_only_after_digest_matches():void{
  $this->enoughSpace();
  $part=5*1024*1024;$data=str_repeat('a',$part).'final part';
  $in=tmpfile();fwrite($in,$data);rewind($in);
  $client=new class{
   public array $parts=[];public bool $completed=false;public bool $aborted=false;
   public function createMultipartUpload(array $a):array{return ['UploadId'=>'test-upload'];}
   public function uploadPart(array $a):array{
    if(!stream_get_meta_data($a['Body'])['seekable'])throw new \RuntimeException('Non-seekable part');
    $bytes=stream_get_contents($a['Body']);
    if(strlen($bytes)!==$a['ContentLength'])throw new \RuntimeException('Part size mismatch');
    $this->parts[]=['number'=>$a['PartNumber'],'bytes'=>strlen($bytes),'sha'=>hash('sha256',$bytes)];
    return ['ETag'=>'etag-'.$a['PartNumber']];
   }
   public function completeMultipartUpload(array $a):array{
    if($a['MultipartUpload']['Parts']!==[['PartNumber'=>1,'ETag'=>'etag-1'],['PartNumber'=>2,'ETag'=>'etag-2']])throw new \RuntimeException('Part list mismatch');
    $this->completed=true;return [];
   }
   public function abortMultipartUpload(array $a):array{$this->aborted=true;return [];}
  };
  try{
   app(BoundedBackupMultipart::class)->upload($client,'private','backups/test',$in,strlen($data),hash('sha256',$data),$part);
   $this->assertTrue($client->completed);$this->assertFalse($client->aborted);
   $this->assertSame([['number'=>1,'bytes'=>$part,'sha'=>hash('sha256',str_repeat('a',$part))],['number'=>2,'bytes'=>10,'sha'=>hash('sha256','final part')]],$client->parts);
  }finally{fclose($in);}
 }
 public function test_truncation_extra_bytes_bad_digest_and_failed_parts_abort_without_completion():void{
  $this->enoughSpace();
  foreach([['short',8,hash('sha256','anything'),false,'size mismatch'],['extra',2,hash('sha256','ex'),false,'size mismatch'],['valid',5,str_repeat('0',64),false,'checksum mismatch'],['valid',5,hash('sha256','valid'),true,'provider failure']] as [$data,$size,$sha,$fail,$message]){
   $in=tmpfile();fwrite($in,$data);rewind($in);
   $client=new class($fail){
    public bool $aborted=false;public bool $completed=false;
    public function __construct(private bool $fail){}
    public function createMultipartUpload(array $a):array{return ['UploadId'=>'test-upload'];}
    public function uploadPart(array $a):array{if($this->fail)throw new \RuntimeException('provider failure');return ['ETag'=>'etag'];}
    public function completeMultipartUpload(array $a):array{$this->completed=true;return [];}
    public function abortMultipartUpload(array $a):array{$this->aborted=true;return [];}
   };
   try{
    app(BoundedBackupMultipart::class)->upload($client,'private','backups/test',$in,$size,$sha,5*1024*1024);
    $this->fail('Invalid input should never complete an upload.');
   }catch(\RuntimeException $e){
    $this->assertStringContainsString($message,$e->getMessage());
    $this->assertTrue($client->aborted);$this->assertFalse($client->completed);
   }finally{fclose($in);}
  }
 }
}
