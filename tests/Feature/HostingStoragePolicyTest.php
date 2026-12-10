<?php
namespace Tests\Feature;

use App\Hosting\{MediaQuota,StoragePolicy};
use App\Models\{User,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Storage};
use Tests\TestCase;

final class HostingStoragePolicyTest extends TestCase{
 use RefreshDatabase;
 public function test_package_snapshot_survives_catalogue_edit():void{
  $this->seed();
  $admin=User::create(['name'=>'Operator','email'=>'storage-policy@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $this->actingAs($admin,'platform');
  $site=Website::firstOrFail();$site->update(['active'=>false]);
  $data=['name'=>'Cloud plan','price_pence'=>500,'storage_type'=>'cloud','local_allowance_gib'=>0,'cloud_allowance_gib'=>50,'enforce_storage'=>1,'extra_cloud_pence'=>10];
  $this->post('http://localhost/platform-admin/hosting/packages',$data)->assertRedirect()->assertSessionHasNoErrors();
  $id=DB::table('hosting_packages')->where('name','Cloud plan')->value('id');
  $this->post('http://localhost/platform-admin/hosting/schedule/'.$site->id,['package_id'=>$id,'billing_interval'=>'monthly'])->assertRedirect()->assertSessionHasNoErrors();
  $policy=$site->fresh()->publisher_profile['hosting_storage_policy'];
  $this->assertSame(50,$policy['cloud_gib']);
  $this->assertTrue($policy['hard']);
  $this->post('http://localhost/platform-admin/hosting/packages/'.$id.'/edit',array_replace($data,['cloud_allowance_gib'=>100,'active'=>1]))->assertRedirect()->assertSessionHasNoErrors();
  $this->assertSame($policy,$site->fresh()->publisher_profile['hosting_storage_policy']);
  $this->assertEquals($policy,StoragePolicy::decode(DB::table('hosting_contracts')->where('publisher_site_id',$site->id)->value('storage_policy')));
  $this->assertSame('90%',StoragePolicy::level(966367642,1));
 }
 public function test_cloud_only_refuses_local_even_when_advisory():void{
  $this->seed();$site=Website::firstOrFail();
  $site->update(['publisher_profile'=>StoragePolicy::apply($site->publisher_profile??[],StoragePolicy::encode(['storage_type'=>'cloud','cloud_allowance_gib'=>10]))]);
  $this->expectExceptionMessage('Media destination is incompatible');
  app(MediaQuota::class)->write($site->id,'test',fn()=>throw new \LogicException('Writer should not run'),false);
 }
 public function test_local_hard_limit_is_enforced():void{
  $this->seed();$site=Website::firstOrFail();Storage::fake('local');
  config(['filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null]);
  $site->update(['publisher_profile'=>StoragePolicy::apply($site->publisher_profile??[],StoragePolicy::encode(['storage_type'=>'local','local_allowance_gib'=>1,'enforce_storage'=>1]))]);
  $path=Storage::disk('local')->path('sites/'.$site->id.'/articles/large.jpg');
  Storage::disk('local')->makeDirectory('sites/'.$site->id.'/articles');
  $handle=fopen($path,'wb');ftruncate($handle,1073741824);fclose($handle);
  $this->expectExceptionMessage('Local original media quota exceeded');
  app(MediaQuota::class)->write($site->id,'x',fn()=>throw new \LogicException('Writer should not run'),false);
 }
}
