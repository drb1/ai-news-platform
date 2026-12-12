<?php
namespace Tests\Feature;

use App\Models\{Article,ArticleRevision,Category,Organisation,User,Website,WebsiteDesign};
use App\Services\{CategoryRetirement,HistoricalCategoryClassification};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CategoryRetirementTest extends TestCase
{
 use RefreshDatabase;

 private function publisher(): array {
  $this->seed();
  $site=Organisation::firstOrFail()->websites()->firstOrFail();
  $owner=User::create(['name'=>'Retirement owner','email'=>'retirement@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  return [$site,$owner];
 }

 private function category(string $slug): Category {
  return Category::create(['slug'=>$slug,'name_ne'=>$slug,'name_en'=>$slug]);
 }

 public function test_retirement_preserves_history_and_restores_content_without_old_categories(): void {
  [$site,$owner]=$this->publisher();
  [$old,$current,$article,$revision,$groupId,$snapshot]=app(CurrentSite::class)->run($site,function()use($site,$owner){
   $old=$this->category('retired-history');
   $current=$this->category('retirement-current');
   $article=Article::create(['user_id'=>$owner->id,'category_id'=>$current->id,'slug'=>'retirement-article','title'=>'Current title','body'=>'Current body','status'=>'draft','revision'=>2]);
   $historical=$article->only(ArticleRevision::FIELDS);
   $historical['title']='Historical title';
   $historical['category_id']=$old->id;
   $historical['additional_category_ids']=[$old->id,$current->id];
   $revision=ArticleRevision::create(['article_id'=>$article->id,'user_id'=>$owner->id,'revision'=>1,'snapshot'=>$historical]);
   $groupId=(string)Str::uuid();
   $snapshot=['categories'=>[$current->only(['id','slug','name_ne','name_en'])],'states'=>[['id'=>$article->id,'source_hash'=>$article->sourceHash(),'revision'=>2,'primary'=>$old->id,'additional'=>[],'status'=>'draft']]];
   DB::table('category_classification_groups')->insert(['id'=>$groupId,'website_id'=>$site->id,'status'=>'applied','snapshot'=>json_encode($snapshot),'results'=>json_encode([$article->id=>['primary'=>$current->slug,'additional'=>[],'requires_review'=>false]]),'created_at'=>now(),'updated_at'=>now()]);
   $service=app(CategoryRetirement::class);
   $preview=$service->retire([$old->id],[$old->slug=>$current->slug],$owner->id);
   $this->assertSame('ready',$preview['status']);
   $this->assertTrue(Category::whereKey($old->id)->exists());
   $this->assertFalse($service->retired($old->id));
   $result=$service->retire([$old->id],[$old->slug=>$current->slug],$owner->id,true);
   $this->assertSame('complete',$result['status']);
   $this->assertSame(1,$result['categories_retired']);
   $this->assertFalse(Category::whereKey($old->id)->exists());
   $this->assertEquals($historical,$revision->fresh()->snapshot);
   $this->assertEquals($snapshot,json_decode(DB::table('category_classification_groups')->where('id',$groupId)->value('snapshot'),true));
   try {
    app(HistoricalCategoryClassification::class)->apply($groupId,true);
    $this->fail('Rollback into retired taxonomy was allowed.');
   } catch(\RuntimeException $e) {
    $this->assertStringContainsString('retired category',$e->getMessage());
   }
   $this->assertSame('applied',DB::table('category_classification_groups')->where('id',$groupId)->value('status'));
   return [$old,$current,$article,$revision,$groupId,$snapshot];
  });
  $url='http://'.$site->domain;
  $this->get($url.'/category/'.$old->slug)->assertStatus(301)->assertRedirect($url.'/category/'.$current->slug);
  $this->get($url.'/en/category/'.$old->slug)->assertStatus(301)->assertRedirect($url.'/en/category/'.$current->slug);
  $this->actingAs($owner)->post($url.'/newsroom/articles/'.$article->id.'/revisions/'.$revision->id.'/restore',['revision'=>2])->assertRedirect();
  app(CurrentSite::class)->run($site,function()use($article,$current,$revision,$old){
   $restored=Article::findOrFail($article->id);
   $this->assertSame('Historical title',$restored->title);
   $this->assertSame('plain',$restored->body_format);
   $this->assertSame((int)$current->id,(int)$restored->category_id);
   $this->assertSame([],$restored->additional_category_ids);
   $this->assertSame((int)$old->id,(int)$revision->fresh()->snapshot['category_id']);
  });
  $this->post($url.'/newsroom/categories',['slug'=>$old->slug,'name_ne'=>'Old','name_en'=>'Old'])->assertSessionHasErrors('slug');
 }

 public function test_live_and_layout_references_block_retirement_and_other_tenant_is_isolated():void {
  [$site,$owner]=$this->publisher();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other','domain'=>'retirement-other.example.test','active'=>true]);
  $otherCat=app(CurrentSite::class)->run($other,fn()=>$this->category('retirement-gone'));
  $gone=app(CurrentSite::class)->run($site,function()use($owner,$otherCat){
   $service=app(CategoryRetirement::class);
   $live=$this->category('retirement-in-use');
   Article::create(['user_id'=>$owner->id,'category_id'=>$live->id,'slug'=>'live-retirement-test','title'=>'Live category','body'=>'Body','status'=>'draft']);
   $this->assertSame('blocked',$service->retire([$live->id],[],$owner->id)['status']);
   try {$service->retire([$live->id],[],$owner->id,true);$this->fail('Live category retired.');}
   catch(\RuntimeException $e){$this->assertStringContainsString('references remain',$e->getMessage());}
   try {$service->retire([$otherCat->id],[],$owner->id,true);$this->fail('Cross-site category retired.');}
   catch(\RuntimeException $e){$this->assertStringContainsString('Invalid retirement set',$e->getMessage());}
   $gone=$this->category('retirement-gone');
   $design=WebsiteDesign::first();
   if(!$design)$design=WebsiteDesign::create(['draft'=>[],'published'=>[],'revision'=>1]);
   $draft=$design->draft??[];$published=$design->published??[];
   $design->update(['draft'=>array_replace($draft,['menu'=>[$gone->id]])]);
   $this->assertSame('blocked',$service->retire([$gone->id],[],$owner->id)['status']);
   $design->update(['draft'=>$draft,'published'=>$published]);
   $service->retire([$gone->id],[],$owner->id,true);
   return $gone;
  });
  $this->get('http://'.$site->domain.'/category/'.$gone->slug)->assertStatus(410);
  $this->get('http://'.$site->domain.'/category/never-existed-retirement')->assertNotFound();
  app(CurrentSite::class)->run($other,function()use($otherCat,$gone){
   $this->assertFalse(app(CategoryRetirement::class)->retired($gone->id));
   $this->assertFalse(app(CategoryRetirement::class)->retiredSlug($gone->slug));
   $this->assertTrue(Category::whereKey($otherCat->id)->exists());
  });
 }

 public function test_relocation_refuses_to_discard_retirement_ledger():void {
  [$site,$owner]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($owner){
   $cat=$this->category('relocation-retired');
   app(CategoryRetirement::class)->retire([$cat->id],[],$owner->id,true);
  });
  $site->update(['active'=>false]);
  try {
   app(\App\Hosting\TenantRelocation::class)->export($site->domain,sys_get_temp_dir());
   $this->fail('Relocation accepted a publisher with retired category history.');
  } catch(\RuntimeException $e) {
   $this->assertStringContainsString('category_retirements',$e->getMessage());
  }
 }

 public function test_command_preview_requires_owner_and_execution_requires_maintenance():void {
  [$site,$owner]=$this->publisher();
  $cat=app(CurrentSite::class)->run($site,fn()=>$this->category('retirement-command'));
  $args=['--domain'=>$site->domain,'--owner'=>$owner->email,'--category'=>[(string)$cat->id]];
  $this->artisan('news:retire-categories',$args)->assertSuccessful();
  $this->artisan('news:retire-categories',$args+['--execute'=>true,'--confirm-domain'=>$site->domain])->assertFailed();
  $this->assertDatabaseHas('categories',['id'=>$cat->id]);
 }
}
