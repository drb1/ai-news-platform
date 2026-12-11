<?php
namespace Tests\Feature;
use App\Hosting\{RemoteLease,RemoteOperations,TenantRelocation};
use App\Models\{RemoteServer,RemoteRelease,Website,Organisation,Plan,Licence,User,Category,Article,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Storage,DB,Artisan,File};
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class RemoteOperationsTest extends TestCase{
 use RefreshDatabase;
 public function test_release_assignment_and_signed_branding_revision():void{
  $this->seed();Storage::fake('local');$pair=sodium_crypto_sign_keypair();
  config(['remote.secret_key'=>base64_encode(sodium_crypto_sign_secretkey($pair)),'remote.public_key'=>base64_encode(sodium_crypto_sign_publickey($pair))]);
  $admin=User::create(['name'=>'Admin','email'=>'remote-release@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $site=Website::firstOrFail();$secret=str_repeat('a',64);$server=RemoteServer::create(['name'=>'Remote','installation_id'=>'c6b3c6de-f9a6-4a0b-9871-0a197af11d61','token_hash'=>hash('sha256',$secret)]);$site->update(['active'=>false,'remote_server_id'=>$server->id]);
  $this->actingAs($admin,'platform');$base='https://localhost/platform-admin';
  $this->post($base.'/remote-releases',['version'=>'v1','image'=>'evil.example/image:latest','confirmed'=>1])->assertSessionHasErrors('image');
  $image='ghcr.io/drb1/ai-news-platform@sha256:'.str_repeat('a',64);
  $this->post($base.'/remote-releases',['version'=>'v1','image'=>$image,'confirmed'=>1])->assertRedirect();$release=RemoteRelease::sole();
  $this->post($base.'/remote-servers/'.$server->id.'/release',['release_id'=>$release->id,'confirm'=>1])->assertRedirect();
  $this->post($base.'/remote-servers/'.$server->id.'/configuration',['primary_color'=>'#123456','owner_name'=>'Remote owner','owner_email'=>'remote-owner@example.test','logo_upload'=>UploadedFile::fake()->image('logo.png',100,40),'confirm'=>1])->assertRedirect();
  $token=$server->installation_id.'.'.$secret;$data=['domain'=>$site->domain,'nonce'=>str_repeat('b',64),'version'=>'old','metrics'=>['database_healthy'=>true]];
  $r=$this->postJson($base.'/remote-heartbeat',$data,['Authorization'=>'Bearer '.$token])->assertOk();
  config(['remote.domain'=>$site->domain,'remote.token'=>$token]);
  $claims=app(RemoteLease::class)->verify($r->json(),$data['nonce']);
  $this->assertSame($image,$claims['release']['image']);$this->assertSame(1,$claims['config_revision']);$this->assertSame('remote-owner@example.test',$claims['config']['owner_email']);
  $logo=$this->get($base.'/remote-logo?revision=1',['Authorization'=>'Bearer '.$token])->assertOk()->getContent();
  $this->assertSame($claims['config']['logo_sha256'],hash('sha256',$logo));
  $this->get($base.'/remote-logo?revision=1')->assertUnauthorized();
  // Apply to an isolated local publisher representation; never export passwords.
  $site->update(['remote_server_id'=>null]);config(['remote.mode'=>true]);Storage::disk('local')->put(RemoteLease::PATH,json_encode($r->json()));
  $ops=app(RemoteOperations::class);$this->assertSame($image,$ops->deployment()['image']);
  $ops->apply($site,$claims,$logo);$owner=$site->members()->wherePivot('role','owner')->sole();
  $this->assertTrue($owner->password_setup_pending);$this->assertSame('remote-owner@example.test',$owner->email);
  $this->assertSame(1,$ops->appliedRevision());$ops->apply($site,$claims,$logo);
  $this->assertSame(1,$site->members()->wherePivot('role','owner')->count());
 }
 public function test_tenant_snapshot_excludes_other_sites_and_restores_to_empty_database():void{
  $this->seed();Storage::fake('local');$sourceDisk=Storage::disk('local');$other=Website::firstOrFail();
  $org=Organisation::create(['name'=>'Move','slug'=>'move']);$plan=Plan::firstOrFail();
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Move','domain'=>'move.example.test','active'=>false]);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now()]);
  $owner=User::create(['name'=>'Move owner','email'=>'move-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $secret=User::create(['name'=>'Other operator','email'=>'other-private@example.test','password'=>'other-password-123456']);$other->members()->attach($secret->id,['role'=>'owner']);
  $image='sites/'.$site->id.'/articles/cover.jpg';$sourceDisk->put($image,'cover');$sourceDisk->put('sites/'.$other->id.'/articles/secret.jpg','private');
  $article=app(CurrentSite::class)->run($site,function()use($owner,$image){$category=Category::create(['slug'=>'news','name_ne'=>'News','name_en'=>'News']);return Article::create(['category_id'=>$category->id,'user_id'=>$owner->id,'title'=>'Preserved','slug'=>'preserved','body'=>'Original','status'=>'published','published_at'=>now()->subDay(),'image_path'=>$image]);});
  $ad=app(CurrentSite::class)->run($site,function()use($owner,$image){
   $asset=\App\Models\MediaAsset::create(['name'=>'Campaign creative','path'=>$image,'user_id'=>$owner->id]);
   return \App\Models\Advertisement::create(['media_asset_id'=>$asset->id,'name'=>'Relocated campaign','placement'=>'home_top','destination'=>'https://example.test','starts_at'=>now()->subMinute(),'active'=>true]);
  });
  DB::table('advertisement_daily_metrics')->insert(['website_id'=>$site->id,'advertisement_id'=>$ad->id,'day'=>now('UTC')->toDateString(),'impressions'=>12,'clicks'=>3]);
  $root=sys_get_temp_dir().'/relocation-'.bin2hex(random_bytes(8));mkdir($root,0700);$snapshot=$root.'/snapshot';mkdir($snapshot,0700);$dest=$root.'/target';mkdir($dest,0700);
  $service=app(TenantRelocation::class);$source=DB::getDefaultConnection();
  try{
   $site->update(['active'=>true]);try{$service->export($site->domain,$snapshot);$this->fail('Active source accepted');}catch(\RuntimeException){}
   $site->update(['active'=>false]);$r=$service->export($site->domain,$snapshot);
   $this->assertSame(1,substr_count(trim(file_get_contents($snapshot.'/rows/advertisement_daily_metrics.jsonl'))."\n","\n"));
   $this->assertSame(1,$r['files']);$this->assertStringNotContainsString('other-private@example.test',file_get_contents($snapshot.'/rows/users.jsonl'));
   $this->assertFileDoesNotExist($snapshot.'/media/sites/'.$other->id.'/articles/secret.jpg');
   $server=RemoteServer::create(['name'=>'Return test','installation_id'=>(string)\Illuminate\Support\Str::uuid(),'token_hash'=>hash('sha256','return-test')]);
   $site->update(['remote_server_id'=>$server->id]);
   $preview=$service->restore($site->domain,$snapshot,$r['manifest_sha256'],false,true,true);
   $this->assertFalse($preview['import_supported']);$this->assertSame(1,$preview['primary_key_collisions']['articles']);$this->assertSame(1,$preview['target_existing_tenant_rows']['articles']);
   $this->assertSame('Preserved',DB::table('articles')->where('id',$article->id)->value('title'));
   $site->update(['remote_server_id'=>null]);
   config(['database.connections.relocation_target'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
   Artisan::call('migrate',['--database'=>'relocation_target','--force'=>true]);
   DB::setDefaultConnection('relocation_target');Storage::set('local',Storage::build(['driver'=>'local','root'=>$dest,'throw'=>true]));
   config(['remote.mode'=>true,'remote.domain'=>$site->domain]);
   $service->restore($site->domain,$snapshot,$r['manifest_sha256'],false);$this->assertSame(0,DB::table('articles')->count());
   $service->restore($site->domain,$snapshot,$r['manifest_sha256'],true);
   $this->assertSame('Preserved',DB::table('articles')->where('id',$article->id)->value('title'));
   $this->assertSame(1,DB::table('websites')->count());$this->assertFalse((bool)DB::table('websites')->value('active'));
   $this->assertTrue((bool)DB::table('users')->where('id',$owner->id)->value('password_setup_pending'));
   $this->assertDatabaseHas('advertisement_daily_metrics',['website_id'=>$site->id,'advertisement_id'=>$ad->id,'impressions'=>12,'clicks'=>3]);
   $this->assertSame('cover',Storage::disk('local')->get($image));
  }finally{DB::setDefaultConnection($source);DB::purge('relocation_target');Storage::set('local',$sourceDisk);File::deleteDirectory($root);}
  $this->assertSame(2,Website::count());$sourceDisk->assertExists($image);
 }
}
