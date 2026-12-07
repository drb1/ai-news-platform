<?php
namespace Tests\Feature;
use App\Editorial\MediaObjects;
use App\Hosting\{PublisherStorage,PublisherBackup};
use App\Models\{Website,Organisation,PublisherStorageProfile,User,RemoteServer,Licence,GlobalAiSetting};
use App\Services\GlobalAi;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublisherInfrastructureTest extends TestCase{
 use RefreshDatabase;
 public function test_dedicated_storage_profiles_preserve_historical_paths_and_backup_scope():void{
  $this->seed();$a=Website::firstOrFail();$org=Organisation::create(['name'=>'Other','slug'=>'other-storage-test']);$b=Website::create(['organisation_id'=>$org->id,'name'=>'Other','domain'=>'other-storage.example.test','active'=>false]);
  $disks=['alpha-media'=>Storage::fake('alpha-media'),'beta-media'=>Storage::fake('beta-media'),'alpha-backup'=>Storage::fake('alpha-backup')];
  Storage::extend('s3',fn($app,$config)=>$disks[$config['bucket']]);
  $create=fn($site,$bucket,$purpose)=>PublisherStorageProfile::create(['website_id'=>$site->id,'uuid'=>(string)Str::uuid(),'purpose'=>$purpose,'provider'=>'contabo','bucket'=>$bucket,'region'=>'eu2','credentials'=>['key'=>'private-key-'.$bucket,'secret'=>'secret-'.$bucket]]);
  $p=$create($a,'alpha-media','media');$q=$create($b,'beta-media','media');$backup=$create($a,'alpha-backup','backup');
  $this->assertStringNotContainsString('secret-alpha-media',DB::table('publisher_storage_profiles')->where('id',$p->id)->value('credentials'));
  $this->assertArrayNotHasKey('credentials',$p->toArray());
  $a->update(['active'=>false,'publisher_profile'=>['media_storage_mode'=>'own','media_storage_uuid'=>$p->uuid,'backup_storage_uuid'=>$backup->uuid]]);
  $b->update(['publisher_profile'=>['media_storage_mode'=>'own','media_storage_uuid'=>$q->uuid]]);
  $ctx=app(CurrentSite::class);
  $path=$ctx->run($a,function(){$path=MediaObjects::newPath('articles','photo.jpg');MediaObjects::put($path,'alpha');return $path;});
  $disks['alpha-media']->assertExists($path);$disks['beta-media']->assertMissing($path);
  $ctx->run($b,function()use($path){$this->assertFalse(MediaObjects::exists($path));});
  $a->update(['publisher_profile'=>['media_storage_mode'=>'local','backup_storage_uuid'=>$backup->uuid]]);
  $ctx->run($a,function()use($path,$a){$this->assertTrue(MediaObjects::exists($path));$this->assertSame('sites/'.$a->id.'/articles/new.jpg',MediaObjects::newPath('articles','new.jpg'));});
  $bytes='encrypted test snapshot';$stream=fopen('php://temp','w+b');fwrite($stream,$bytes);rewind($stream);
  $name='tenant-20261205T120000Z-0123456789abcdef.tar.age';
  try{$key=app(PublisherBackup::class)->upload($a,$name,$stream,strlen($bytes),hash('sha256',$bytes),str_repeat('a',64));}finally{fclose($stream);}
  $this->assertSame($bytes,$disks['alpha-backup']->get($key));$disks['beta-media']->assertMissing($key);
  $this->assertDatabaseHas('publisher_backup_records',['website_id'=>$a->id,'sha256'=>hash('sha256',$bytes)]);
  $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
  app(PublisherStorage::class)->profile($b,'media',$p->uuid);
 }
 public function test_contabo_configuration_and_exact_storage_namespace():void{
  $storage=app(PublisherStorage::class);
  $this->assertStringContainsString('contabo',PublisherStorage::rules()['provider']);
  $p=new PublisherStorageProfile(['provider'=>'contabo','bucket'=>'private-test','credentials'=>['key'=>'test-key','secret'=>'test-secret']]);
  foreach(['eu2','usc1','sin1'] as $location){
   $p->region=$location;$config=$storage->config($p);
   $this->assertSame('https://'.$location.'.contabostorage.com',$config['endpoint']);
   $this->assertSame('default',$config['region']);
   $this->assertTrue($config['use_path_style_endpoint']);
   $this->assertSame('private',$config['visibility']);
   $this->assertFalse($config['http']['allow_redirects']);
  }
  $a=(string)Str::uuid();$b=(string)Str::uuid();
  $source=['prefix'=>'sites/1/objects/b-'.$a,'uuid'=>$a];
  $this->assertTrue(PublisherStorage::ownsObject($source,$source['prefix'].'/articles/a.jpg'));
  $this->assertFalse(PublisherStorage::ownsObject($source,'sites/1/objects/b-'.$b.'/articles/a.jpg'));
  $this->assertFalse(PublisherStorage::ownsObject($source,'sites/10/objects/b-'.$a.'/articles/a.jpg'));
  $shared=['prefix'=>'sites/1/objects','uuid'=>null];
  $this->assertTrue(PublisherStorage::ownsObject($shared,'sites/1/objects/articles/a.jpg'));
  $this->assertFalse(PublisherStorage::ownsObject($shared,$source['prefix'].'/articles/a.jpg'));
  $p->region='https://127.0.0.1';
  $this->expectException(\RuntimeException::class);$storage->config($p);
 }
 public function test_gateway_enforces_installation_domain_entitlement_and_reserved_allowance():void{
  $this->seed();$site=Website::firstOrFail();$org=$site->organisation;$lic=$org->licence;
  $lic->plan->update(['features'=>['cms','ai.summary']]);$lic->update(['ai_mode'=>'gateway']);
  GlobalAiSetting::create(['settings'=>['enabled'=>true,'openai_key'=>'central-secret','openai_model'=>'test-central-model']]);
  DB::table('publisher_ai_policies')->insert(['organisation_id'=>$org->id,'daily_units'=>1,'monthly_units'=>2,'created_at'=>now(),'updated_at'=>now()]);
  $secret=str_repeat('b',64);$server=RemoteServer::create(['name'=>'Remote test','installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256',$secret)]);
  $site->update(['active'=>false,'remote_server_id'=>$server->id]);
  $token=$server->installation_id.'.'.$secret;$base='https://localhost/platform-admin/remote-ai';
  Http::preventStrayRequests();
  Http::fake(['api.openai.com/v1/responses'=>Http::response(['status'=>'completed','output'=>[],'usage'=>['input_tokens'=>10,'output_tokens'=>5]])]);
  $body=['domain'=>$site->domain,'kind'=>'summary','request_id'=>(string)Str::uuid(),'payload'=>['model'=>'client-model','tools'=>[['type'=>'web_search']],'input'=>'{"title":"Story"}','instructions'=>'Summarize','text'=>['format'=>['schema'=>['type'=>'object','properties'=>['points'=>['type'=>'array','items'=>['type'=>'string']]],'required'=>['points'],'additionalProperties'=>false]]]]];
  $this->postJson($base,$body)->assertUnauthorized();
  $this->postJson($base,array_replace($body,['domain'=>'wrong.example.test']),['Authorization'=>'Bearer '.$token])->assertForbidden();
  $this->postJson($base,$body,['Authorization'=>'Bearer '.$token])->assertOk()->assertDontSee('central-secret');
  Http::assertSent(fn($r)=>$r->hasHeader('Authorization','Bearer central-secret')&&$r['model']==='test-central-model'&&!isset($r['tools']));
  $this->postJson($base,$body,['Authorization'=>'Bearer '.$token])->assertConflict();
  $this->postJson($base,array_replace($body,['request_id'=>(string)Str::uuid()]),['Authorization'=>'Bearer '.$token])->assertTooManyRequests();
  Http::assertSentCount(1);$this->assertDatabaseHas('global_ai_requests',['organisation_id'=>$org->id,'status'=>'generated','units'=>1,'input_tokens'=>10,'output_tokens'=>5]);
 }
}
