<?php
namespace Tests\Feature;
use App\Models\{Website,User,PublisherStorageProfile};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;
final class BackblazeProvisioningTest extends TestCase{
 use RefreshDatabase;
 private const AUTH='https://api.backblazeb2.com/b2api/v4/b2_authorize_account';
 private const API='https://api123.backblazeb2.com/b2api/v4/';
 private function setupProvider():void{
  config(['remote.mode'=>false,'hosting.backblaze.enabled'=>true,'hosting.backblaze.key'=>'management-id','hosting.backblaze.secret'=>'management-secret','filesystems.news_backup_destination'=>'s3','filesystems.disks.news_backups.endpoint'=>'https://s3.eu-central-003.backblazeb2.com','filesystems.disks.news_backups.key'=>'backup-id','filesystems.disks.news_backups.secret'=>'backup-secret']);
  Http::preventStrayRequests();
 }
 private function auth(string $id):array{return ['accountId'=>$id,'authorizationToken'=>'token-'.$id,'apiInfo'=>['storageApi'=>['apiUrl'=>'https://api123.backblazeb2.com','s3ApiUrl'=>'https://s3.eu-central-003.backblazeb2.com','allowed'=>['buckets'=>null,'capabilities'=>['listBuckets','writeBuckets','writeKeys','deleteKeys','readBucketEncryption','writeBucketEncryption']]]]];}
 private function admin():User{return User::create(['name'=>'Operator','email'=>'cloud-operator@example.test','password'=>'test-password-123456','role'=>'platform_admin']);}
 public function test_disabled_provisioning_and_same_account_are_blocked():void{
  $this->seed();$s=Website::firstOrFail();$s->update(['remote_server_id'=>null]);$this->setupProvider();
  $this->actingAs($this->admin(),'platform');
  $url='http://localhost/platform-admin/cloud-storage/'.$s->id.'/provision';
  $data=['bucket'=>'test-publisher-media','confirmed'=>1];
  config(['hosting.backblaze.enabled'=>false]);Http::fake();
  $this->post($url,$data)->assertSessionHasErrors('storage');Http::assertNothingSent();
  config(['hosting.backblaze.enabled'=>true]);Http::fake([self::AUTH=>Http::response($this->auth('same-account'))]);
  $this->post($url,$data)->assertSessionHasErrors('storage');
  Http::assertNotSent(fn($r)=>$r->method()==='POST');
  $this->assertDatabaseMissing('publisher_storage_profiles',['bucket'=>'test-publisher-media']);
 }
 public function test_private_bucket_and_restricted_key_are_verified_before_assignment():void{
  $this->seed();$s=Website::firstOrFail();$s->update(['remote_server_id'=>null]);$this->setupProvider();
  $disk=Storage::fake('b2-provision-test');
  Storage::shouldReceive('build')->once()->withArgs(fn($c)=>$c['bucket']==='test-publisher-media'&&$c['key']==='new-id'&&$c['secret']==='new-secret')->andReturn($disk);
  Http::fake(function($r){
   if($r->url()===self::AUTH)return Http::response($this->auth($r->hasHeader('Authorization','Basic '.base64_encode('management-id:management-secret'))?'media-account':'backup-account'));
   if($r->url()===self::API.'b2_list_buckets')return Http::response(['buckets'=>[]]);
   if($r->url()===self::API.'b2_create_bucket')return Http::response(['bucketId'=>'bucket-id','bucketName'=>$r['bucketName'],'bucketType'=>$r['bucketType'],'defaultServerSideEncryption'=>['value'=>['mode'=>'SSE-B2']]]);
   if($r->url()===self::API.'b2_create_key')return Http::response(['applicationKeyId'=>'new-id','applicationKey'=>'new-secret','bucketIds'=>$r['bucketIds'],'capabilities'=>$r['capabilities']]);
   return Http::response([],400);
  });
  $this->actingAs($this->admin(),'platform')->get('http://localhost/platform-admin/cloud-storage')->assertOk()->assertSee('Create and assign bucket');
  $this->post('http://localhost/platform-admin/cloud-storage/'.$s->id.'/provision',['bucket'=>'test-publisher-media','retention_days'=>30,'confirmed'=>1])->assertRedirect('http://localhost/platform-admin/publisher-storage/'.$s->id);
  Http::assertSent(fn($r)=>$r->url()===self::API.'b2_create_bucket'&&$r['bucketType']==='allPrivate'&&$r['defaultServerSideEncryption']['mode']==='SSE-B2'&&$r['lifecycleRules'][0]['daysFromUploadingToHiding']===null);
  Http::assertSent(fn($r)=>$r->url()===self::API.'b2_create_key'&&$r['bucketIds']===['bucket-id']&&!in_array('writeKeys',$r['capabilities']));
  $p=PublisherStorageProfile::where('bucket','test-publisher-media')->sole();
  $this->assertSame($p->uuid,$s->fresh()->publisher_profile['media_storage_uuid']);
  $this->assertSame('own',$s->fresh()->publisher_profile['media_storage_mode']);
  $this->assertStringNotContainsString('new-secret',$p->getRawOriginal('credentials'));
  $this->assertDatabaseHas('platform_audits',['action'=>'website.backblaze_provisioned','subject_id'=>$s->id]);
 }
}
