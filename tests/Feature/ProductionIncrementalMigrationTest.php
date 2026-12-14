<?php
namespace Tests\Feature;

use App\Import\{ProductionIncremental,WordPressExport,WordPressMigration};
use App\Models\{Article,Category,Licence,Organisation,Plan,User,Website,WordPressImport};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ProductionIncrementalMigrationTest extends TestCase{
 use RefreshDatabase;
 private function setupSite():array{
  config(['remote.mode'=>false,'lnn.deployment_role'=>'production']);
  Storage::fake('local');
  $org=Organisation::create(['slug'=>'incremental-nnh','name'=>'Nepal News HD fixture']);
  $plan=Plan::create(['code'=>'incremental-test','name'=>'CMS test','features'=>['cms'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now()->subDay(),'ai_mode'=>'disabled']);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Nepal News HD fixture','domain'=>'incremental-nnh.example.test','active'=>true]);
  $owner=User::create(['name'=>'Owner','email'=>'incremental-owner@example.test','password'=>'fixture-password']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,fn()=>Category::create(['slug'=>'news','name_en'=>'News','name_ne'=>'समाचार']));
  return [$site,$owner];
 }
 private function row(int $id,string $title,string $category='news'):array{
  return ['ID'=>(string)$id,'post_title'=>$title,'post_content'=>'<p>Sample article text</p>','post_name'=>'wp-'.$id,'post_date_gmt'=>'2025-11-20 10:00:00','post_modified_gmt'=>'2025-11-20 10:00:00','categories_and_tags'=>json_encode([['id'=>1,'name'=>ucfirst($category),'slug'=>$category,'taxonomy'=>'category','parent'=>0]]),'featured_image'=>null];
 }
 public function test_new_articles_publish_only_when_clean_and_existing_edits_survive():void{
  [$site,$owner]=$this->setupSite();
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $migration=app(WordPressMigration::class);$export=app(WordPressExport::class);
   // Initial historical import (draft mode remains available in production).
   $old=$migration->preview($export->readRows([$this->row(100,'Original')],'en'),null,false,false,$owner->id);
   $migration->advance($old->id,$owner->id);
   $existing=Article::where('legacy_id',100)->sole();
   $existing->update(['title'=>'Local editorial correction','status'=>'published','revision'=>2]);
   $before=$existing->fresh()->getRawOriginal();
   $source=$export->readRows([$this->row(100,'Changed at WordPress'),$this->row(101,'Clean new post'),$this->row(102,'Needs category review','unknown-category')],'en');
   $production=ProductionIncremental::options($site,$owner->id,$site->domain,100,'news');
   $job=$migration->preview($source,null,true,true,$owner->id,str_repeat('a',64),true,$production);
   try{$migration->advance($job->id,$owner->id);$this->fail('Unconfirmed resume accepted.');}catch(\RuntimeException $e){$this->assertStringContainsString('original CLI options',$e->getMessage());}
   $this->assertSame(0,$job->fresh()->processed);
   $result=$migration->advance($job->id,$owner->id,5,$production);
   $this->assertSame('completed',$result->status);
   $this->assertSame(2,$result->imported);$this->assertSame(1,$result->skipped);
   $this->assertSame($before,$existing->fresh()->getRawOriginal());
   $results=collect($result->report['results'])->keyBy('id');
   $this->assertCount(3,$results);
   $this->assertSame('review',$results->get(100)['status']);
   $this->assertSame('imported',$results->get(101)['status']);
   $new=Article::where('legacy_id',101)->sole();
   $this->assertSame('published',$new->status);$this->assertFalse($new->import_translation);
   $held=Article::where('legacy_id',102)->sole();
   $this->assertSame('draft',$held->status);$this->assertSame('news',$held->category->slug);
   $this->assertSame('held_draft',$results->get(102)['status']);
   $this->assertFalse(Category::where('slug','unknown-category')->exists());
   $retry=$migration->preview($source,null,true,true,$owner->id,str_repeat('a',64),true,$production);
   $this->assertSame(0,$migration->advance($retry->id,$owner->id,5,$production)->imported);
   $this->assertSame(3,Article::count());
  });
 }
 public function test_missing_historical_id_cannot_be_restored_and_plain_production_publish_is_blocked():void{
  [$site,$owner]=$this->setupSite();
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $migration=app(WordPressMigration::class);
   $source=app(WordPressExport::class)->readRows([$this->row(99,'Previously missing')],'en');
   try{$migration->preview($source,null,false,true,$owner->id);$this->fail('Normal production publish accepted.');}catch(\RuntimeException $e){$this->assertStringContainsString('only on staging',$e->getMessage());}
   try{ProductionIncremental::options($site,$owner->id,'other.example.test',100,'news');$this->fail('Wrong domain accepted.');}catch(\RuntimeException $e){$this->assertStringContainsString('exact target domain',$e->getMessage());}
   $production=ProductionIncremental::options($site,$owner->id,$site->domain,100,'news');
   $job=$migration->preview($source,null,true,true,$owner->id,str_repeat('b',64),true,$production);
   try{$migration->advance($job->id,$owner->id,5,$production);$this->fail('Historical missing ID restored.');}catch(\RuntimeException $e){$this->assertStringContainsString('Historical missing ID',$e->getMessage());}
   $this->assertSame(0,Article::count());$this->assertSame(0,$job->fresh()->processed);
  });
 }
}
