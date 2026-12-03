<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Organisation,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
final class DailyBriefingTest extends TestCase{
 use RefreshDatabase;
 public function test_homepage_selects_latest_published_video_across_formats_and_editions():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Briefing editor','email'=>'briefing@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $video=app(CurrentSite::class)->run($site,function()use($owner){
   $base=['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'body'=>'Fixture for editorial briefing','status'=>'published','published_at'=>now()->subMinutes(5)];
   Article::create(array_replace($base,['slug'=>'lead-story','title'=>'Lead news headline','featured'=>true]));
   Article::create(array_replace($base,['slug'=>'old-video','title'=>'Older video','youtube_id'=>'OLDVID00001']));
   Article::create(array_replace($base,['slug'=>'future-video','title'=>'Future video','youtube_id'=>'FUTURE00001','published_at'=>now()->addHour()]));
   Article::create(array_replace($base,['slug'=>'draft-video','title'=>'Draft video','youtube_id'=>'DRAFT000001','status'=>'draft']));
   return Article::create(array_replace($base,['slug'=>'new-short','title'=>'Latest published short','youtube_id'=>'NEWVIDEO001','source_language'=>'en','is_short'=>true,'published_at'=>now()->subMinute()]));
  });
  $otherOrg=Organisation::create(['slug'=>'foreign-briefing','name'=>'Other publisher']);
  $other=Website::create(['organisation_id'=>$otherOrg->id,'name'=>'Other','domain'=>'foreign-briefing.example.test','active'=>true]);
  app(CurrentSite::class)->run($other,function()use($owner){
   $cat=Category::create(['slug'=>'news','name_ne'=>'News','name_en'=>'News']);
   Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Foreign video','slug'=>'foreign-video','body'=>'Other publisher','status'=>'published','published_at'=>now(),'youtube_id'=>'FOREIGN0001']);
  });
  $base='http://'.$site->domain;
  foreach(['/','/en'] as $path)$this->get($base.$path)->assertOk()->assertSee('class="daily-briefing"',false)->assertSee('/embed/NEWVIDEO001',false)->assertDontSee('/embed/FUTURE00001',false)->assertDontSee('/embed/DRAFT000001',false)->assertDontSee('/embed/FOREIGN0001',false);
  app(CurrentSite::class)->run($site,fn()=>$video->update(['status'=>'archived']));
  $this->get($base.'/')->assertSee('/embed/OLDVID00001',false)->assertDontSee('/embed/NEWVIDEO001',false);
  app(CurrentSite::class)->run($site,function(){
   $d=array_replace(app(Design::class)->defaults(),['headline_layout'=>'stack','hero_video_mode'=>'manual','hero_youtube_id'=>'MANUAL00001']);
   WebsiteDesign::create(['draft'=>$d,'published'=>$d,'revision'=>1]);
  });
  $this->get($base.'/')->assertOk()->assertSee('class="headline-stack"',false)->assertSee('/embed/MANUAL00001',false);
 }
}
