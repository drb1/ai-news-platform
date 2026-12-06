<?php
namespace Tests\Feature;
use App\Hosting\TenantRelocation;
use App\Models\{Article,Category,Licence,Organisation,Plan,RemoteServer,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan,DB,File,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

final class TenantReturnIntegrationTest extends TestCase{
 use RefreshDatabase;
 public function test_remote_return_preserves_central_tenant_and_licence():void{$this->runReturn(false);}
 public function test_return_can_reconcile_verified_central_owner_and_branding():void{$this->runReturn(true);}
 private function runReturn(bool $reconcile):void{
  $this->seed();Storage::fake('local');
  config(['remote.mode'=>false,'filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null]);
  $central=DB::getDefaultConnection();$centralDisk=Storage::disk('local');
  $existing=Website::firstOrFail();$existingArticle=app(CurrentSite::class)->run($existing,function(){
   $owner=User::create(['name'=>'Existing editor','email'=>'existing-return@example.test','password'=>'test-password-123456']);
   $cat=Category::firstOrFail();
   return Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Existing central article','slug'=>'keep-central','body'=>'Keep this','status'=>'draft']);
  });
  $org=Organisation::create(['name'=>'Return publisher','slug'=>'return-publisher']);$plan=Plan::firstOrFail();
  $server=RemoteServer::create(['name'=>'Return server','installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256','return-secret')]);
  $target=Website::create(['organisation_id'=>$org->id,'name'=>'Placeholder','domain'=>'return.example.test','active'=>false,'remote_server_id'=>$server->id]);
  $lic=Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now(),'ai_mode'=>'disabled']);
  app(CurrentSite::class)->run($target,fn()=>Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']));
  $centralOwner=null;$centralLogo=null;
  if($reconcile){
   $centralOwner=User::create(['name'=>'Central owner','email'=>'remote-return-owner@example.test','password'=>'central-password-123456']);$target->members()->attach($centralOwner->id,['role'=>'owner']);
   $centralLogo=app(CurrentSite::class)->run($target,function()use($centralOwner,$target,$centralDisk){
    $path='sites/'.$target->id.'/library/logo.jpg';$centralDisk->put($path,'central logo');
    $logo=\App\Models\MediaAsset::create(['user_id'=>$centralOwner->id,'name'=>'Logo','path'=>$path]);
    \App\Models\WebsiteDesign::create(['draft'=>['logo_id'=>$logo->id,'accent'=>'#123456'],'published'=>['logo_id'=>$logo->id,'accent'=>'#123456'],'revision'=>1]);return $logo;
   });
  }
  $dir=sys_get_temp_dir().'/return-'.bin2hex(random_bytes(8));mkdir($dir,0700);mkdir($dir.'/source',0700);mkdir($dir.'/snapshot',0700);
  try{
   config(['database.connections.return_source'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
   Artisan::call('migrate',['--database'=>'return_source','--force'=>true]);DB::setDefaultConnection('return_source');
   Storage::set('local',Storage::build(['driver'=>'local','root'=>$dir.'/source','throw'=>true]));
   $sourceOrg=Organisation::create(['slug'=>'return-publisher','name'=>'Return publisher']);
   $sourcePlan=Plan::create(['code'=>'remote-test','name'=>'Remote','features'=>['cms'],'website_limit'=>1,'editor_limit'=>2,'active'=>true]);
   Licence::create(['organisation_id'=>$sourceOrg->id,'plan_id'=>$sourcePlan->id,'kind'=>'complimentary','status'=>'active','starts_at'=>now(),'ai_mode'=>'disabled']);
   $source=Website::create(['organisation_id'=>$sourceOrg->id,'domain'=>$target->domain,'name'=>'Remote publisher','active'=>false]);
   $owner=User::create(['name'=>'Remote editor','email'=>'remote-return-owner@example.test','password'=>'test-password-123456']);$source->members()->attach($owner->id,['role'=>'owner']);
   $path='sites/'.$source->id.'/articles/a.jpg';Storage::disk('local')->put($path,'cover');
   app(CurrentSite::class)->run($source,function()use($owner,$path){
    $cat=Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']);
    Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Returned article','slug'=>'return-article','body'=>'Original','status'=>'published','published_at'=>now()->subDay(),'image_path'=>$path]);
   });
   if($reconcile)app(CurrentSite::class)->run($source,fn()=>\App\Models\WebsiteDesign::create(['draft'=>['accent'=>'#abcdef'],'published'=>['accent'=>'#abcdef'],'revision'=>1]));
   $service=app(TenantRelocation::class);$export=$service->export($source->domain,$dir.'/snapshot');
   DB::setDefaultConnection($central);Storage::set('local',$centralDisk);
   $pre=$service->returnToCentral($target->domain,$dir.'/snapshot',$export['manifest_sha256'],false,$reconcile);
   $this->assertTrue($pre['import_supported']);$this->assertFalse($pre['executed']);
   $this->assertSame(0,DB::table('articles')->where('website_id',$target->id)->count());
   $result=$service->returnToCentral($target->domain,$dir.'/snapshot',$export['manifest_sha256'],true,$reconcile);
   $this->assertTrue($result['executed']);
   $returned=DB::table('articles')->where('website_id',$target->id)->sole();
   $this->assertSame('Returned article',$returned->title);$this->assertNotEquals($existingArticle->id,$returned->id);
   $this->assertSame('cover',$centralDisk->get($returned->image_path));
   if($reconcile){
    $this->assertEquals($centralOwner->id,$returned->user_id);$this->assertSame('Central owner',$centralOwner->fresh()->name);
    $d=app(CurrentSite::class)->run($target,fn()=>\App\Models\WebsiteDesign::firstOrFail());
    $this->assertEquals($centralLogo->id,$d->published['logo_id']);$this->assertSame('#123456',$d->published['accent']);
   }
   $this->assertSame('Existing central article',DB::table('articles')->where('id',$existingArticle->id)->value('title'));
   $this->assertSame('lifetime',$lic->fresh()->kind);
   $this->assertNull($target->fresh()->remote_server_id);$this->assertFalse($target->fresh()->active);$this->assertFalse($server->fresh()->enabled);
   $this->assertDatabaseHas('hosting_return_records',['publisher_site_id'=>$target->id,'manifest_sha256'=>$export['manifest_sha256']]);
  }finally{DB::setDefaultConnection($central);DB::purge('return_source');Storage::set('local',$centralDisk);File::deleteDirectory($dir);}
 }
}
