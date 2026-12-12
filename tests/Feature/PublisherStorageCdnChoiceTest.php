<?php
namespace Tests\Feature;

use App\Editorial\{CentralMedia,MediaObjects,PublisherCdn};
use App\Models\{Article,Category,Organisation,PublisherStorageProfile,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublisherStorageCdnChoiceTest extends TestCase
{
 use RefreshDatabase;

 private function fixture():array
 {
  $this->seed();
  $site=Organisation::firstOrFail()->websites()->firstOrFail();
  $site->update(['domain'=>'publisher-choice.example.test','active'=>true,'publisher_profile'=>[]]);
  $owner=User::create(['name'=>'Storage owner','email'=>'storage-owner@example.test','password'=>'test-password-123']);
  $editor=User::create(['name'=>'Storage editor','email'=>'storage-editor@example.test','password'=>'test-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $site->members()->attach($editor->id,['role'=>'editor']);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other publisher','domain'=>'other-choice.example.test','active'=>true]);
  return [$site,$owner,$editor,$other];
 }
 private function profile(Website $site):PublisherStorageProfile
 {
  return PublisherStorageProfile::create(['website_id'=>$site->id,'uuid'=>(string)Str::uuid(),'purpose'=>'media','provider'=>'r2','bucket'=>'test-private','region'=>'auto','account'=>str_repeat('a',32),'credentials'=>['key'=>'secret-access-fixture','secret'=>'secret-key-fixture']]);
 }
 public function test_owner_can_select_own_storage_without_moving_existing_media():void
 {
  [$site,$owner,$editor,$other]=$this->fixture();
  $profile=$this->profile($site);$foreign=$this->profile($other);
  $base='http://'.$site->domain.'/newsroom/storage';
  $this->actingAs($editor)->get($base)->assertForbidden();
  $this->post($base.'/select',['purpose'=>'media','selection'=>$profile->uuid])->assertForbidden();
  $this->actingAs($owner)->get($base)->assertOk()->assertDontSee('secret-access-fixture')->assertDontSee('secret-key-fixture');
  $this->post($base.'/select',['purpose'=>'media','selection'=>$foreign->uuid])->assertNotFound();
  $this->post($base.'/select',['purpose'=>'media','selection'=>$profile->uuid])->assertRedirect();
  $fresh=$site->fresh();
  $this->assertSame($profile->uuid,$fresh->publisher_profile['media_storage_uuid']);
  app(CurrentSite::class)->run($fresh,function()use($fresh,$profile){
   $this->assertSame('sites/'.$fresh->id.'/objects/b-'.$profile->uuid.'/uploads/new.png',MediaObjects::newPath('uploads','new.png'));
   $this->assertFalse(MediaObjects::remote('sites/'.$fresh->id.'/uploads/old.png'));
  });
  $this->post($base.'/select',['purpose'=>'media','selection'=>'local'])->assertRedirect();
  $this->assertSame('local',$site->fresh()->publisher_profile['media_storage_mode']);
  $this->assertDatabaseHas('publisher_storage_profiles',['uuid'=>$profile->uuid,'website_id'=>$site->id]);
  $site->update(['publisher_profile'=>['hosting_storage_policy'=>['type'=>'cloud']]]);
  $this->post($base.'/select',['purpose'=>'media','selection'=>'local'])->assertSessionHasErrors('selection');
 }

 public function test_routing_acknowledgement_is_required_only_for_activation():void
 {
  [$site,$owner]=$this->fixture();
  $base='http://'.$site->domain.'/newsroom/cdn';
  $host='cdn.'.$site->domain;
  $this->actingAs($owner)->post($base,['action'=>'prepare','hostname'=>$host])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertSame($host,$site->fresh()->publisher_profile['publisher_cdn_pending_host']);
  $this->post($base,['action'=>'activate'])->assertSessionHasErrors('routing_ready');
  $this->assertNull(PublisherCdn::deliveryHost($site->fresh()));
  $this->post($base,['action'=>'cancel'])->assertRedirect();
  $this->assertArrayNotHasKey('publisher_cdn_pending_token',$site->fresh()->publisher_profile);
 }

 public function test_custom_hostname_requires_owner_and_dns_proof():void
 {
  [$site,$owner,$editor,$other]=$this->fixture();
  $base='http://'.$site->domain.'/newsroom/cdn';
  $host='cdn.'.$site->domain;
  $this->actingAs($editor)->post($base,['action'=>'prepare','hostname'=>$host])->assertForbidden();
  $this->actingAs($owner)->post($base,['action'=>'prepare','hostname'=>'cdn.'.$other->domain])->assertSessionHasErrors('hostname');
  $this->post($base,['action'=>'prepare','hostname'=>$host])->assertRedirect();
  $p=$site->fresh()->publisher_profile;
  $token=$p['publisher_cdn_pending_token'];
  $this->assertSame('publisher',PublisherCdn::mode($site->fresh()));
  $this->assertNull(PublisherCdn::resolve($host));
  $this->get('https://'.$host.'/cdn-verification/'.$token)->assertOk()->assertSee('news-platform-cdn='.$token);
  $this->get('https://'.$host.'/cdn-verification/'.str_repeat('f',48))->assertNotFound();
  $this->mock(PublisherCdn::class,function($mock)use($host,$token){
   $mock->shouldReceive('verifyDns')->once()->with($host,$token)->andReturn(false);
   $mock->shouldReceive('verifyDns')->once()->with($host,$token)->andReturn(true);
  });
  $this->post($base,['action'=>'activate','routing_ready'=>1])->assertSessionHasErrors('hostname');
  $this->assertSame('publisher',PublisherCdn::mode($site->fresh()));
  $this->post($base,['action'=>'activate','routing_ready'=>1])->assertRedirect();
  $this->assertSame($host,PublisherCdn::deliveryHost($site->fresh()));
  $this->assertSame($site->id,PublisherCdn::resolve($host)->id);
  $this->assertArrayNotHasKey('publisher_cdn_pending_token',$site->fresh()->publisher_profile);
  $this->post($base,['action'=>'publisher'])->assertRedirect();
  $this->assertNull(PublisherCdn::deliveryHost($site->fresh()));
  $this->assertNull(PublisherCdn::resolve($host));
 }

 public function test_branded_media_routes_are_isolated_and_preserve_public_derivative_rules():void
 {
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD WebP required');
  [$site,$owner,$editor,$other]=$this->fixture();
  config(['lnn.news_image_cdn_ttl'=>60,'lnn.central_media_host'=>'shared-cdn.example.test']);
  $host='media.'.$site->domain;
  $site->update(['publisher_profile'=>['publisher_cdn_mode'=>'custom','publisher_cdn_host'=>$host,'publisher_cdn_verified_at'=>now()->toIso8601String(),'versioned_cdn_urls'=>false]]);
  Storage::fake('local');
  [$published,$draft]=app(CurrentSite::class)->run($site,function()use($site,$owner){
   $path='sites/'.$site->id.'/uploads/test.png';
   $image=imagecreatetruecolor(240,160);imagefill($image,0,0,imagecolorallocate($image,40,80,120));
   ob_start();imagepng($image);$bytes=ob_get_clean();
   Storage::disk('local')->put($path,$bytes);
   $category=Category::firstOrFail();
   $values=['user_id'=>$owner->id,'category_id'=>$category->id,'title'=>'Example','body'=>'Published content','source_language'=>'ne','image_path'=>$path,'is_demo'=>false,'published_at'=>now()->subMinute()];
   $published=Article::create($values+['slug'=>'custom-cdn-published','status'=>'published']);
   $draft=Article::create($values+['slug'=>'custom-cdn-draft','status'=>'draft']);
   $this->assertSame('https://media.'.$site->domain.'/media/'.$site->id.'/'.$published->id.'/ne/featured.webp',CentralMedia::featured($published,false));
   return [$published,$draft];
  });
  $url='https://'.$host.'/media/'.$site->id.'/';
  $this->get($url.$published->id.'/ne/featured.webp')->assertOk()->assertHeader('Content-Type','image/webp')->assertHeaderMissing('Set-Cookie');
  $this->get($url.$draft->id.'/ne/featured.webp')->assertNotFound();
  $this->get($url.$published->id.'/en/featured.webp')->assertNotFound();
  $this->get('https://'.$host.'/media/'.$other->id.'/'.$published->id.'/ne/featured.webp')->assertNotFound();
  $this->get('https://'.$host.'/newsroom')->assertNotFound();
  $this->get('https://'.$host.'/storage/private/test.png')->assertNotFound();
  $this->withHeader('Range','bytes=0-10')->get($url.$published->id.'/ne/featured.webp')->assertStatus(416);
  $site->update(['domain'=>'changed.example.test']);
  $this->assertNull(PublisherCdn::resolve($host));
 }
}
