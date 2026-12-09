<?php
namespace Tests\Feature;
use App\Console\NewsObjectBackup;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class ObjectBackupCacheTest extends TestCase{
 public function test_verified_local_copy_and_corruption_rejection():void{
  Storage::fake('local');$disk=Storage::disk('local');
  $old='sites/2/objects/b-ee12f2ba-192f-46e1-b08c-d643aa1cf564/articles/a.jpg';$new='sites/2/restored-objects/b-ee12f2ba-192f-46e1-b08c-d643aa1cf564/articles/a.jpg';
  $disk->put($new,'original');$target=$disk->path('archive.jpg');$manifest=[$old=>['local'=>$new,'bytes'=>8,'sha256'=>hash('sha256','original')]];
  $service=app(NewsObjectBackup::class);$this->assertTrue($service->cachedCopy(2,$old,8,$manifest,$target));$this->assertSame('original',file_get_contents($target));$this->assertFalse($service->cachedCopy(2,$old,8,[],$target));
  $disk->put($new,'modified');$this->expectExceptionMessage('Cached object verification failed');$service->cachedCopy(2,$old,8,$manifest,$disk->path('bad.jpg'));
 }
}
