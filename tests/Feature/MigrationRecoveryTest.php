<?php
namespace Tests\Feature;
use App\Import\MigrationRecovery;
use App\Models\{Article,User,Website,Category};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class MigrationRecoveryTest extends TestCase{
 use RefreshDatabase;
 public function test_approval_requires_owner_confirmation_and_current_revision_and_preserves_original_date():void{
  $this->seed();Storage::fake('local');$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Recovery owner','email'=>'recovery@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $editor=User::create(['name'=>'Recovery editor','email'=>'recovery-editor@example.test','password'=>'test-password-123456']);$site->members()->attach($editor->id,['role'=>'editor']);
  [$a,$b]=app(CurrentSite::class)->run($site,function()use($owner){
   $make=function($id,$body,$issues)use($owner){$a=Article::create(['legacy_id'=>$id,'slug'=>'recovery-'.$id,'title'=>'Original title '.$id,'body'=>$body,'body_format'=>'plain','category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'status'=>'draft','published_at'=>'2020-01-01 12:00:00','revision'=>1]);$a->forceFill(['legacy_data'=>['source'=>'wordpress','migration_issues'=>$issues],'import_translation'=>false])->save();return $a;};
   return [$make(90001,'Original article',['Missing or unsupported media: 2020/01/photo.jpg']),$make(90002,'',['Empty sanitized body: no original text available.'])];
  });
  $url='http://'.$site->domain.'/newsroom/wordpress-import/recovery';
  $this->actingAs($editor)->get($url)->assertForbidden();
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('Original title 90001');
  $this->post($url.'/approve',['items'=>[$a->id.':1'],'publish'=>1])->assertSessionHasErrors('confirm');
  $this->post($url.'/approve',['items'=>[$a->id.':2',$b->id.':1'],'confirm'=>1,'publish'=>1])->assertRedirect();
  $this->assertDatabaseHas('articles',['id'=>$a->id,'status'=>'draft']);
  $this->post($url.'/approve',['items'=>[$a->id.':1'],'confirm'=>1,'publish'=>1])->assertRedirect();
  app(CurrentSite::class)->run($site,function()use($a,$b){$fresh=$a->fresh();$this->assertSame('published',$fresh->status);$this->assertSame('2020-01-01 12:00:00',$fresh->published_at->format('Y-m-d H:i:s'));$this->assertTrue($fresh->import_translation);$this->assertNotEmpty($fresh->legacy_data['migration_issues']);$this->assertSame('draft',$b->fresh()->status);});
 }
 public function test_exact_media_recovery_is_preview_first_and_idempotent():void{
  $this->seed();Storage::fake('local');$disk=Storage::disk('local');$disk->makeDirectory('fixture/2020/01');
  $im=imagecreatetruecolor(20,20);imagejpeg($im,$disk->path('fixture/2020/01/photo.jpg'));unset($im);
  $site=Website::firstOrFail();$owner=User::create(['name'=>'Recovery owner','email'=>'exact@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function()use($owner,$disk){
   $a=Article::create(['legacy_id'=>90003,'slug'=>'exact-90003','title'=>'Original title','body'=>'Original article','body_format'=>'plain','category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'status'=>'draft','published_at'=>'2020-01-01 12:00:00','revision'=>1]);
   $a->forceFill(['legacy_data'=>['source'=>'wordpress','image_path'=>'2020/01/photo.jpg','migration_issues'=>['Missing or unsupported media: 2020/01/photo.jpg']],'import_translation'=>false])->save();
   $service=app(MigrationRecovery::class);$root=$disk->path('fixture');
   $this->assertCount(1,$service->recover($a->id,$owner->id,$root,false,0));$this->assertNull($a->fresh()->image_path);
   $this->assertCount(1,$service->recover($a->id,$owner->id,$root,true,0));$fresh=$a->fresh();$disk->assertExists($fresh->image_path);$this->assertSame('draft',$fresh->status);$this->assertFalse($fresh->import_translation);
   $this->assertSame([],$service->recover($a->id,$owner->id,$root,true,0));
  });
 }
 public function test_missing_media_cleanup_keeps_referenced_and_existing_records():void{
  $this->seed();Storage::fake('local');$disk=Storage::disk('local');$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Cleanup owner','email'=>'cleanup@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function()use($site,$owner,$disk){
   $make=fn($name)=>\App\Models\MediaAsset::create(['user_id'=>$owner->id,'name'=>$name,'path'=>'sites/'.$site->id.'/library/'.$name.'.jpg']);
   $keep=$make('referenced');$remove=$make('orphan');$existing=$make('existing');$disk->put($existing->path,'test');
   $site->update(['publisher_profile'=>['recovery_placeholder_asset_id'=>$keep->id]]);
   $svc=app(\App\Import\MissingMediaCleanup::class);$preview=$svc->run(false,fn($line)=>null);
   $this->assertSame(2,$preview['missing']);$this->assertSame(1,$preview['unreferenced']);$this->assertNotNull($remove->fresh());
   $result=$svc->run(true,fn($line)=>null);$this->assertSame(1,$result['deleted']);$this->assertNull($remove->fresh());$this->assertNotNull($keep->fresh());$this->assertNotNull($existing->fresh());
  });
 }
 public function test_untitled_opt_in_preserves_original_title_and_holds_record():void{
  $source=['posts'=>[['ID'=>90004,'post_title'=>'','post_content'=>'<p>Original body.</p>','post_name'=>'90004','post_date_gmt'=>'2020-01-01 12:00:00','post_status'=>'publish','post_type'=>'post','post_password'=>'']]];
  $export=app(\App\Import\WordPressExport::class);
  $strict=$export->readTablesResilient($source,'wp_','en');$this->assertCount(1,$strict['quarantine']);
  $recovery=$export->readTablesResilient($source,'wp_','en',true);$this->assertCount(1,$recovery['articles']);
  $a=$recovery['articles'][0];$this->assertSame('',$a['legacy_data']['original_title']);$this->assertStringStartsWith('Untitled legacy article #',$a['title']);$this->assertNotEmpty($a['migration_issues']);$this->assertStringContainsString('Original body.',$a['body']);
 }
}
