<?php
namespace Tests\Feature;

use App\Models\{Website,Organisation,User};
use App\Services\{StorageInventory,ServerOverview};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,Storage};
use Tests\TestCase;

final class PlatformStorageTest extends TestCase{
 use RefreshDatabase;
 public function test_storage_inventory_is_tenant_bounded_and_read_only():void{
  $this->seed();Storage::fake('local');Storage::fake('news_objects');
  config(['filesystems.news_media'=>'s3','filesystems.disks.news_objects.bucket'=>'test-only']);
  $site=Website::firstOrFail();$other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other storage','domain'=>'other-storage.example.test','active'=>true]);
  $local=Storage::disk('local');
  $local->put('sites/'.$site->id.'/articles/a.jpg','1234567890');
  $local->put('sites/'.$site->id.'/watermarked/a.webp','12345');
  $local->put('sites/'.$other->id.'/articles/b.jpg',str_repeat('x',100));
  $local->put('unrelated.txt','outside');
  $link=$local->path('sites/'.$site->id.'/library-link');
  if(function_exists('symlink'))symlink($local->path('sites/'.$other->id),$link);
  Storage::disk('news_objects')->put('sites/'.$site->id.'/objects/articles/a.jpg','123456');
  Storage::disk('news_objects')->put('sites/'.$other->id.'/objects/articles/b.jpg',str_repeat('x',100));
  $inventory=app(StorageInventory::class);$inventory->request($site->id);$this->assertTrue($inventory->pending($site->id));
  $snapshot=$inventory->scan($site);
  $this->assertTrue($snapshot['local']['complete']);$this->assertSame(15,$snapshot['local']['bytes']);$this->assertSame(2,$snapshot['local']['files']);
  $this->assertSame(5,$snapshot['local']['groups']['watermarked']['bytes']);
  $this->assertSame('complete',$snapshot['remote']['status']);$this->assertSame(6,$snapshot['remote']['bytes']);$this->assertSame(1,$snapshot['remote']['files']);
  $this->assertFalse($inventory->pending($site->id));$this->assertEquals($snapshot,$inventory->snapshot($site->id));
  $local->assertExists('sites/'.$other->id.'/articles/b.jpg');$local->assertExists('sites/'.$site->id.'/articles/a.jpg');
  if(is_link($link))unlink($link);
 }
 public function test_superadmin_storage_access_and_advisory_budget():void{
  $this->seed();Storage::fake('local');config(['filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null]);
  $site=Website::firstOrFail();$site->update(['publisher_profile'=>['contact_email'=>'contact@example.test']]);
  $owner=User::create(['name'=>'Owner','email'=>'storage-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $admin=User::create(['name'=>'Operator','email'=>'storage-admin@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $url='http://localhost/platform-admin/server-storage';$this->get($url)->assertRedirect();
  $this->actingAs($owner,'platform')->get($url)->assertForbidden();
  $this->post($url.'/'.$site->id.'/budget',['warning_gib'=>10])->assertForbidden();
  $this->actingAs($admin,'platform')->get($url)->assertOk()->assertSee('Publisher storage inventory')->assertSee($site->domain);
  $this->getJson($url.'/status')->assertOk()->assertJsonStructure(['disk'=>['total','free','reserve'],'memory','database','queue','active_transfers','media_backend','backup_destination'])->assertJsonPath('disk.reserve',15360*1048576);
  $this->post($url.'/'.$site->id.'/budget',['warning_gib'=>-1])->assertSessionHasErrors('warning_gib');
  $this->post($url.'/'.$site->id.'/budget',['warning_gib'=>10])->assertRedirect();
  $this->assertSame(10,$site->fresh()->publisher_profile['storage_warning_gib']);$this->assertSame('contact@example.test',$site->fresh()->publisher_profile['contact_email']);
  $this->post($url.'/'.$site->id.'/inventory')->assertRedirect();
  $this->assertTrue(app(StorageInventory::class)->pending($site->id));
  $this->artisan('platform:storage-inventory',['--limit'=>1])->assertSuccessful();
  $this->assertNotNull(app(StorageInventory::class)->snapshot($site->id));
  $this->assertFalse(app(StorageInventory::class)->pending($site->id));
  $this->post($url.'/'.$site->id.'/budget',['warning_gib'=>''])->assertRedirect();
  $this->assertArrayNotHasKey('storage_warning_gib',$site->fresh()->publisher_profile);
  $this->assertDatabaseHas('platform_audits',['action'=>'website.storage_warning_updated','subject_id'=>$site->id]);
  $this->get('http://'.$site->domain.'/platform-admin/server-storage')->assertNotFound();
 }

 public function test_backblaze_publisher_storage_builds_private_regional_s3_configuration():void{
  $service=app(\App\Hosting\PublisherStorage::class);
  $profile=new \App\Models\PublisherStorageProfile(['provider'=>'backblaze','bucket'=>'publisher-private','region'=>'eu-central-003','credentials'=>['key'=>'test-key-id','secret'=>'test-secret']]);
  $config=$service->config($profile);
  $this->assertSame('https://s3.eu-central-003.backblazeb2.com',$config['endpoint']);
  $this->assertSame('eu-central-003',$config['region']);
  $this->assertSame('private',$config['visibility']);
  $this->assertTrue($config['use_path_style_endpoint']);
  $this->assertSame('publisher-private',$config['bucket']);
  $this->assertSame('test-key-id',$config['key']);
  $profile->region='https://invalid.example';
  $this->expectExceptionMessage('Unsupported Backblaze B2 region');
  $service->config($profile);
 }
 public function test_backblaze_profile_form_and_verified_destination_selection():void{
  $this->seed();
  $site=Website::firstOrFail();$site->update(['remote_server_id'=>null]);
  $admin=User::create(['name'=>'Operator','email'=>'b2-storage@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $url='http://localhost/platform-admin/publisher-storage/'.$site->id;
  $service=\Mockery::mock(\App\Hosting\PublisherStorage::class)->makePartial();
  $service->shouldReceive('test')->once()->withArgs(function($profile)use($site){
   return $profile->website_id===$site->id&&$profile->provider==='backblaze'&&$profile->purpose==='media'&&$profile->region==='eu-central-003';
  })->andReturnNull();
  $this->instance(\App\Hosting\PublisherStorage::class,$service);
  $this->actingAs($admin,'platform')->get($url)->assertOk()->assertSee('Backblaze B2');
  $this->post($url,['purpose'=>'media','provider'=>'backblaze','bucket'=>'publisher-private','region'=>'eu-central-003','access_key'=>'test-key-id','secret_key'=>'test-secret'])->assertRedirect($url);
  $profile=\App\Models\PublisherStorageProfile::where('website_id',$site->id)->where('provider','backblaze')->sole();
  $this->assertSame('own',$site->fresh()->publisher_profile['media_storage_mode']);
  $this->assertSame($profile->uuid,$site->fresh()->publisher_profile['media_storage_uuid']);
  $this->assertSame('test-secret',$profile->credentials['secret']);
  $this->assertStringNotContainsString('test-secret',$profile->getRawOriginal('credentials'));
  $this->get($url)->assertOk()->assertDontSee('test-secret');
 }
}
