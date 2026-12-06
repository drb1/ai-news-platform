<?php
namespace Tests\Feature;
use App\Editorial\MediaObjects;
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class MediaQuotaTest extends TestCase{
 use RefreshDatabase;
 public function test_managed_ledger_reserves_before_write_and_never_refunds_failed_reservation():void{
  $this->seed();Storage::fake('local');config(['filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null]);
  $site=Website::firstOrFail();$site->update(['publisher_profile'=>['storage_hard_gib'=>1,'storage_managed_ledger'=>true]]);
  $disk=Storage::disk('local');$prefix='sites/'.$site->id.'/articles/';
  $disk->put($prefix.'existing.jpg','x');$fp=fopen($disk->path($prefix.'existing.jpg'),'r+b');ftruncate($fp,1073741822);fclose($fp);
  $quota=app(\App\Hosting\MediaQuota::class);
  try{$quota->write($site->id,'x',fn()=>throw new \RuntimeException('Simulated failed write'));$this->fail('Write failure swallowed');}catch(\RuntimeException $e){$this->assertSame('Simulated failed write',$e->getMessage());}
  app(CurrentSite::class)->run($site,function()use($prefix,$disk){
   try{MediaObjects::put($prefix.'blocked.jpg','xx');$this->fail('Unreserved media accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('quota exceeded',$e->getMessage());}
   MediaObjects::put($prefix.'allowed.jpg','x');$disk->assertExists($prefix.'allowed.jpg');
  });
 }
 public function test_quota_rejects_over_limit_and_preserves_other_tenants():void{
  $this->seed();Storage::fake('local');config(['filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null]);
  $site=Website::firstOrFail();$site->update(['publisher_profile'=>['storage_hard_gib'=>1]]);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other','domain'=>'quota-other.example.test','active'=>true]);
  $disk=Storage::disk('local');$disk->put('sites/'.$other->id.'/articles/unrelated.jpg','other');
  app(CurrentSite::class)->run($site,function()use($site,$disk){
   $prefix='sites/'.$site->id.'/articles/';$disk->put($prefix.'existing.jpg','x');
   $fp=fopen($disk->path($prefix.'existing.jpg'),'r+b');ftruncate($fp,1073741823);fclose($fp);
   try{MediaObjects::put($prefix.'blocked.jpg','xx');$this->fail('Over quota accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('quota exceeded',$e->getMessage());}
   $disk->assertMissing($prefix.'blocked.jpg');
   MediaObjects::put($prefix.'allowed.jpg','x');$disk->assertExists($prefix.'allowed.jpg');
  });
  $disk->assertExists('sites/'.$other->id.'/articles/unrelated.jpg');
 }
}
