<?php
namespace Tests\Feature;

use App\Hosting\TenantRelocation;
use App\Models\PublisherStorageProfile;
use App\Models\{Article,ArticleRevision,Category,Licence,MediaAsset,Organisation,Plan,ReaderAccount,ReaderComment,ReaderCommentReaction,RemoteServer,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan,DB,File,Hash,Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublisherRoundTripAcceptanceTest extends TestCase{
 use RefreshDatabase;
 private function refused(callable $operation,string $message):void{
  try{$operation();$this->fail('Unsafe operation accepted: '.$message);}
  catch(\RuntimeException $e){$this->assertStringContainsString($message,$e->getMessage());}
 }
 private function tenant(string $domain,string $slug,Plan $plan,bool $active=false,?int $remote=null):Website{
  $org=Organisation::create(['slug'=>$slug,'name'=>$slug]);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now(),'ai_mode'=>'disabled']);
  return Website::create(['organisation_id'=>$org->id,'name'=>$slug,'domain'=>$domain,'active'=>$active,'remote_server_id'=>$remote]);
 }
 public function test_central_to_dedicated_and_back_preserves_content_and_isolation():void{
  config(['remote.mode'=>false,'filesystems.news_media'=>'local','filesystems.disks.news_objects.bucket'=>null,'lnn.deployment_role'=>'staging']);
  Storage::fake('local');$centralDisk=Storage::disk('local');$central=DB::getDefaultConnection();
  $domain='round-trip.example.test';$service=app(TenantRelocation::class);$ctx=app(CurrentSite::class);
  $plan=Plan::create(['code'=>'roundtrip-central','name'=>'Central plan','features'=>['cms'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
  $other=$this->tenant('unrelated.example.test','unrelated',$plan,true);
  $otherUser=User::create(['name'=>'Unrelated owner','email'=>'unrelated@example.test','password'=>'unrelated-password-123']);
  $otherArticle=$ctx->run($other,function()use($otherUser){
   $cat=Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']);
   return Article::create(['category_id'=>$cat->id,'user_id'=>$otherUser->id,'title'=>'Unrelated central content','slug'=>'original','body'=>'Unchanged','status'=>'published','published_at'=>now()->subDay()]);
  });
  $server=RemoteServer::create(['name'=>'Round-trip server','installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256','original-token')]);
  $target=$this->tenant($domain,'roundtrip-central',$plan,false,$server->id);
  $ctx->run($target,fn()=>Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']));
  $target->update(['integration_secrets'=>['google_client_id'=>'central-only-client'],'publisher_profile'=>['storage_warning_gib'=>12]]);
  $contract=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$target->id,'monthly_price_pence'=>1499,'created_at'=>now(),'updated_at'=>now()]);
  $dir=sys_get_temp_dir().'/roundtrip-'.bin2hex(random_bytes(8));mkdir($dir,0700);
  foreach(['outbound','inbound','source-media','remote-media'] as $folder)mkdir($dir.'/'.$folder,0700);
  try{
   // Two independent databases besides the central destination. Both schema versions are identical.
   foreach(['roundtrip_source','roundtrip_remote'] as $connection){
    config(['database.connections.'.$connection=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
    $this->assertSame(0,Artisan::call('migrate',['--database'=>$connection,'--force'=>true]));
   }
   DB::setDefaultConnection('roundtrip_source');
   $sourceDisk=Storage::build(['driver'=>'local','root'=>$dir.'/source-media','throw'=>true]);Storage::set('local',$sourceDisk);
   $sourcePlan=Plan::create(['code'=>'roundtrip-origin','name'=>'Origin plan','features'=>['cms'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
   $source=$this->tenant($domain,'roundtrip-origin',$sourcePlan,true);
   $shared=Storage::fake('news_objects');$dedicated=Storage::fake('roundtrip-dedicated');
   Storage::extend('s3',fn($app,$config)=>$dedicated);
   config(['filesystems.disks.news_objects.bucket'=>'shared-test']);
   $profile=PublisherStorageProfile::create(['website_id'=>$source->id,'uuid'=>(string)Str::uuid(),'purpose'=>'media','provider'=>'contabo','bucket'=>'roundtrip-dedicated','region'=>'eu2','credentials'=>['key'=>'source-only-key','secret'=>'source-only-secret']]);
   $otherSource=$this->tenant('other-source.example.test','other-source',$sourcePlan,true);
   $otherPrefix='sites/'.$otherSource->id.'/';
   $sourceDisk->put($otherPrefix.'library/cover.jpg','unrelated local');
   $shared->put($otherPrefix.'objects/articles/cover.jpg','unrelated shared');
   $dedicated->put($otherPrefix.'objects/b-'.$profile->uuid.'/articles/cover.jpg','unrelated dedicated');
   $sharedPath='sites/'.$source->id.'/objects/library/shared.jpg';
   $dedicatedPath='sites/'.$source->id.'/objects/b-'.$profile->uuid.'/library/dedicated.jpg';
   $shared->put($sharedPath,'shared original');
   $dedicated->put($dedicatedPath,'historical dedicated original');
   // Same dedicated prefix present in the shared bucket must not shadow the real original.
   $shared->put($dedicatedPath,'wrong bucket bytes');
   $source->update(['integration_secrets'=>['google_client_id'=>'must-not-transfer'],'publisher_profile'=>['contact_email'=>'publisher@example.test'],'auto_translation'=>true]);
   $owner=User::create(['name'=>'Publisher owner','email'=>'roundtrip-owner@example.test','password'=>'original-password-123']);
   $source->members()->attach($owner->id,['role'=>'owner']);
   $path='sites/'.$source->id.'/library/cover.jpg';$sourceDisk->put($path,'original-cover-bytes');
   [$article,$asset]=$ctx->run($source,function()use($owner,$path,$sharedPath,$dedicatedPath){
    $cat=Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']);
    $asset=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Original cover','path'=>$path]);
    MediaAsset::create(['user_id'=>$owner->id,'name'=>'Shared original','path'=>$sharedPath]);
    MediaAsset::create(['user_id'=>$owner->id,'name'=>'Dedicated original','path'=>$dedicatedPath]);
    $a=Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Original published story','slug'=>'original','body'=>'Original body','source_language'=>'ne','status'=>'published','published_at'=>now()->subDay(),'image_path'=>$path,'inline_media'=>[['asset_id'=>$asset->id,'after'=>1,'caption'=>'Cover']]]);
    ArticleRevision::create(['article_id'=>$a->id,'user_id'=>$owner->id,'revision'=>1,'snapshot'=>['category_id'=>$cat->id,'title'=>$a->title,'image_path'=>$path,'inline_media'=>$a->inline_media]]);
    $a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'Translated story','body'=>'Translated body','language'=>'en'],'approved_at'=>now()]);
    WebsiteDesign::create(['draft'=>['logo_id'=>$asset->id,'menu'=>[$cat->id]],'published'=>['logo_id'=>$asset->id,'menu'=>[$cat->id]],'revision'=>1]);
    $reader=ReaderAccount::create(['provider'=>'google','provider_subject'=>'synthetic-reader','name'=>'Reader']);
    $parent=ReaderComment::create(['article_id'=>$a->id,'reader_account_id'=>$reader->id,'body'=>'Parent comment','status'=>'approved']);
    $child=ReaderComment::create(['article_id'=>$a->id,'reader_account_id'=>$reader->id,'parent_id'=>$parent->id,'body'=>'Child comment','status'=>'approved']);
    ReaderCommentReaction::create(['reader_comment_id'=>$child->id,'reader_account_id'=>$reader->id,'reaction'=>'like']);
    return [$a,$asset];
   });
   $this->refused(fn()=>$service->export($domain,$dir.'/outbound'),'Deactivate the local source');
   $source->update(['active'=>false]);
   $out=$service->export($domain,$dir.'/outbound');
   $this->assertSame(3,$out['files']);$this->assertSame(1,DB::table('articles')->count());
   $manifest=json_decode(file_get_contents($dir.'/outbound/manifest.json'),true,512,JSON_THROW_ON_ERROR);
   $this->assertEqualsCanonicalizing([$path,$sharedPath,$dedicatedPath],array_keys($manifest['files']));
   $this->assertSame(hash('sha256','historical dedicated original'),$manifest['files'][$dedicatedPath]['sha256']);
   $this->assertDirectoryDoesNotExist($dir.'/outbound/media/'.rtrim($otherPrefix,'/'));
   $this->assertStringNotContainsString('source-only-secret',file_get_contents($dir.'/outbound/rows/websites.jsonl'));
   $this->assertFileDoesNotExist($dir.'/outbound/rows/publisher_storage_profiles.jsonl');
   config(['filesystems.disks.news_objects.bucket'=>null]);
   // Restore only into an empty remote installation, with the exact checksum.
   DB::setDefaultConnection('roundtrip_remote');config(['remote.mode'=>true,'remote.domain'=>$domain]);
   $remoteDisk=Storage::build(['driver'=>'local','root'=>$dir.'/remote-media','throw'=>true]);Storage::set('local',$remoteDisk);
   $this->refused(fn()=>$service->restore($domain,$dir.'/outbound',str_repeat('0',64),false),'Manifest digest mismatch');
   $preview=$service->restore($domain,$dir.'/outbound',$out['manifest_sha256'],false,true);
   $this->assertFalse($preview['executed']);$this->assertSame(0,Website::count());
   $this->assertTrue($service->restore($domain,$dir.'/outbound',$out['manifest_sha256'],true,true)['executed']);
   $remote=Website::sole();$this->assertSame($source->id,$remote->id);$this->assertFalse($remote->active);$this->assertNull($remote->integration_secrets);$this->assertFalse($remote->auto_translation);
   $remoteOwner=User::sole();$this->assertTrue($remoteOwner->password_setup_pending);$this->assertFalse(Hash::check('original-password-123',$remoteOwner->password));
   $this->assertSame('original-cover-bytes',$remoteDisk->get($path));
   $this->assertSame(2,$preview['localized_objects']);
   foreach([['Shared original','shared original'],['Dedicated original','historical dedicated original']] as [$name,$bytes]){
    $asset=$ctx->run($remote,fn()=>MediaAsset::where('name',$name)->sole());
    $this->assertStringStartsWith('sites/'.$remote->id.'/restored-objects/',$asset->path);
    $this->assertSame($bytes,$remoteDisk->get($asset->path));
   }
   $this->refused(fn()=>$service->restore($domain,$dir.'/outbound',$out['manifest_sha256'],true),'Target is not empty');
   // Represent editorial activity on the independent installation before returning.
   $remote->update(['active'=>true,'tagline'=>'Updated while independent']);
   $remotePath='sites/'.$remote->id.'/library/new.jpg';$remoteDisk->put($remotePath,'new-cover-bytes');
   $ctx->run($remote,function()use($remoteOwner,$remotePath){
    $cat=Category::firstOrFail();$original=Article::where('slug','original')->sole();
    $this->assertSame('Translated story',$original->editionTitle(true));
    $this->assertSame('Child comment',ReaderComment::whereNotNull('parent_id')->sole()->body);
    $asset=MediaAsset::create(['user_id'=>$remoteOwner->id,'name'=>'New cover','path'=>$remotePath]);
    Article::create(['category_id'=>$cat->id,'user_id'=>$remoteOwner->id,'title'=>'Independent publication','slug'=>'remote-new','body'=>'New remote article','status'=>'published','published_at'=>now()->subMinute(),'image_path'=>$remotePath,'inline_media'=>[['asset_id'=>$asset->id,'after'=>1]]]);
   });
   $remote->update(['active'=>false]);$back=$service->export($domain,$dir.'/inbound');
   $this->assertSame(4,$back['files']);
   DB::setDefaultConnection($central);config(['remote.mode'=>false,'remote.domain'=>null]);Storage::set('local',$centralDisk);
   $pre=$service->returnToCentral($domain,$dir.'/inbound',$back['manifest_sha256'],false);
   $this->assertTrue($pre['import_supported']);$this->assertFalse($pre['executed']);
   $this->assertSame(0,DB::table('articles')->where('website_id',$target->id)->count());
   // Verify checksum rejection before any write, then restore the exact bytes.
   $file=$dir.'/inbound/media/'.$remotePath;file_put_contents($file,'corrupted bytes');
   $this->refused(fn()=>$service->returnToCentral($domain,$dir.'/inbound',$back['manifest_sha256'],true),'Media scope or checksum mismatch');
   $this->assertSame(0,DB::table('articles')->where('website_id',$target->id)->count());file_put_contents($file,'new-cover-bytes');
   $result=$service->returnToCentral($domain,$dir.'/inbound',$back['manifest_sha256'],true);
   $this->assertTrue($result['executed']);$this->assertFalse($target->fresh()->active);$this->assertNull($target->fresh()->remote_server_id);
   $this->assertFalse($server->fresh()->enabled);$this->assertNotSame(hash('sha256','original-token'),$server->fresh()->token_hash);
   $this->assertSame('Updated while independent',$target->fresh()->tagline);
   $this->assertSame('central-only-client',$target->fresh()->integration_secrets['google_client_id']);
   $this->assertSame(12,$target->fresh()->publisher_profile['storage_warning_gib']);
   $this->assertSame('publisher@example.test',$target->fresh()->publisher_profile['contact_email']);
   $this->assertDatabaseHas('hosting_contracts',['id'=>$contract,'publisher_site_id'=>$target->id,'monthly_price_pence'=>1499]);
   $this->assertDatabaseHas('articles',['id'=>$otherArticle->id,'website_id'=>$other->id,'title'=>'Unrelated central content']);
   $ctx->run($target->fresh(),function()use($target,$centralDisk,$otherArticle){
    $original=Article::where('slug','original')->sole();$new=Article::where('slug','remote-new')->sole();
    $this->assertNotEquals($otherArticle->id,$original->id);
    $this->assertSame('Translated story',$original->editionTitle(true));
    foreach([[$original,'original-cover-bytes'],[$new,'new-cover-bytes']] as [$a,$bytes]){
     $this->assertStringStartsWith('sites/'.$target->id.'/returned-',$a->image_path);
     $this->assertSame($bytes,$centralDisk->get($a->image_path));
     $this->assertSame($a->image_path,MediaAsset::findOrFail($a->inline_media[0]['asset_id'])->path);
    }
    foreach([['Shared original','shared original'],['Dedicated original','historical dedicated original']] as [$name,$bytes]){
     $asset=MediaAsset::where('name',$name)->sole();$this->assertStringStartsWith('sites/'.$target->id.'/returned-',$asset->path);
     $this->assertSame($bytes,$centralDisk->get($asset->path));
    }
    $revision=ArticleRevision::sole();$this->assertEquals($original->id,$revision->article_id);$this->assertEquals($original->category_id,$revision->snapshot['category_id']);
    $this->assertSame($original->image_path,$revision->snapshot['image_path']);
    $design=WebsiteDesign::sole();$this->assertEquals($original->inline_media[0]['asset_id'],$design->published['logo_id']);
    $parent=ReaderComment::whereNull('parent_id')->sole();$child=ReaderComment::whereNotNull('parent_id')->sole();$this->assertEquals($parent->id,$child->parent_id);$this->assertEquals($original->id,$child->article_id);
    $this->assertEquals($child->id,ReaderCommentReaction::sole()->reader_comment_id);
    $cat=Category::firstOrFail();$newDraft=Article::create(['category_id'=>$cat->id,'user_id'=>$original->user_id,'title'=>'Sequence check','slug'=>'sequence-check','body'=>'New draft','status'=>'draft']);
    $this->assertGreaterThan(max($original->id,$new->id),$newDraft->id);
   });
   $this->assertDatabaseHas('hosting_return_records',['publisher_site_id'=>$target->id,'manifest_sha256'=>$back['manifest_sha256']]);
   $this->refused(fn()=>$service->returnToCentral($domain,$dir.'/inbound',$back['manifest_sha256'],true),'Require an inactive single-site central placeholder');
   $this->get('https://'.$domain.'/news/remote-new')->assertNotFound();
   $target->fresh()->update(['active'=>true,'domain_verified_at'=>now()]);
   $this->get('https://'.$domain.'/news/remote-new')->assertOk()->assertSee('Independent publication');
   $this->get('https://'.$domain.'/en/news/original')->assertOk()->assertSee('Translated story');
   $this->get('https://unrelated.example.test/news/original')->assertOk()->assertSee('Unrelated central content')->assertDontSee('Independent publication');
   // Neither source is destructively deleted by the migration.
   DB::setDefaultConnection('roundtrip_source');$this->assertSame(1,DB::table('articles')->count());$this->assertSame('original-cover-bytes',$sourceDisk->get($path));
   DB::setDefaultConnection('roundtrip_remote');$this->assertSame(2,DB::table('articles')->count());$this->assertSame('new-cover-bytes',$remoteDisk->get($remotePath));
  }finally{
   DB::setDefaultConnection($central);config(['remote.mode'=>false,'remote.domain'=>null]);Storage::set('local',$centralDisk);
   DB::purge('roundtrip_source');DB::purge('roundtrip_remote');File::deleteDirectory($dir);
  }
 }
}
