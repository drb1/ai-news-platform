<?php
namespace Tests\Feature;

use App\Editorial\HomepageFeeds;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HomepageVideoSelectionTest extends TestCase{
 use RefreshDatabase;

 public function test_live_hero_and_showcase_preserve_selection_and_tenant_scope():void{
  $this->seed();
  config(['lnn.deployment_role'=>'production']);
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other videos','domain'=>'other-video.example.test','active'=>true]);
  $user=User::create(['name'=>'Video editor','email'=>'video-selection@example.test','password'=>'test-password-123']);
  $this->travelTo(now()->addDay()->startOfSecond());
  $ctx=app(CurrentSite::class);
  $create=function(Category $cat,string $slug,string $youtube,int $minutes,array $extra=[])use($user){
   return Article::create(array_replace(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>$slug,'title'=>$slug,'body'=>'Video story','status'=>'published','published_at'=>now()->subMinutes($minutes),'youtube_id'=>$youtube,'source_language'=>'ne'], $extra));
  };
  $foreign=$ctx->run($other,function()use($create){
   $cat=Category::create(['slug'=>'video-tests','name_ne'=>'Video','name_en'=>'Video']);
   return $create($cat,'other-video','OtherVideo1',0);
  });
  $ctx->run($site,function()use($create,$foreign){
   $cat=Category::create(['slug'=>'video-tests','name_ne'=>'Video','name_en'=>'Video']);
   $invalid=$create($cat,'bad-video','invalid',1);
   $english=$create($cat,'english-video','EnglishVid1',2,['source_language'=>'en']);
   $latest=$create($cat,'latest-video','LatestVid01',3);
   $create($cat,'duplicate-video','LatestVid01',4);
   $second=$create($cat,'second-video','SecondVid01',5);
   $third=$create($cat,'third-video','ThirdVideo1',6);
   $fourth=$create($cat,'fourth-video','FourthVid01',7);
   $pin=$create($cat,'pinned-video','PinnedVid01',8);
   $create($cat,'future-video','FutureVid01',-1);
   $create($cat,'draft-video','DraftVideo1',0,['status'=>'draft']);
   $short=$create($cat,'short-video','ShortVideo1',0,['is_short'=>true]);
   $design=app(Design::class);
   $feeds=app(HomepageFeeds::class);
   $settings=['hero_video_mode'=>'latest','hero_youtube_id'=>'ManualVid01'];
   $section=['layout'=>'video_showcase','video_featured_id'=>$pin->id];
   config(['lnn.homepage_video_selection'=>false]);
   $oldHero=$design->heroVideo($settings,false);
   $oldRows=$feeds->section($cat,$section,false,false)['stories']->pluck('id')->all();
   config(['lnn.homepage_video_selection'=>true]);
   $hero=$design->heroVideo($settings,false);
   // The hero historically includes Shorts and both languages; the showcase does not.
   $this->assertSame($oldHero['id'],$hero['id']);
   $this->assertSame('ShortVideo1',$hero['id']);
   $this->assertFalse($hero['article']->relationLoaded('outputs'));
   $this->assertSame('ManualVid01',$design->heroVideo(['hero_video_mode'=>'manual','hero_youtube_id'=>'ManualVid01'])['id']);
   $manual=$design->heroVideo(['hero_video_mode'=>'manual','hero_youtube_id'=>'bad'],false);
   $this->assertSame($hero['id'],$manual['id']);
   DB::enableQueryLog();DB::flushQueryLog();
   try{
    $rows=$feeds->section($cat,$section,false,false)['stories'];
    $queries=DB::getQueryLog();
   }finally{DB::disableQueryLog();DB::flushQueryLog();}
   $this->assertSame($oldRows,$rows->pluck('id')->all());
   $this->assertSame([$pin->id,$latest->id,$second->id,$third->id,$fourth->id],$rows->pluck('id')->all());
   $this->assertFalse($rows->first()->relationLoaded('outputs'));
   $this->assertSame('LatestVid01',$rows[1]->youtube_id);
   $this->assertTrue(collect($queries)->contains(fn($q)=>str_contains($q['query'],'"articles"."id", "articles"."youtube_id"')));
   $this->assertSame([$english->id],$feeds->section($cat,['layout'=>'video_showcase','video_featured_id'=>$foreign->id],true,false)['stories']->pluck('id')->all());
   $short->update(['status'=>'draft']);
   $this->assertSame($english->id,$design->heroVideo($settings,false)['article']->id);
   $latest->update(['status'=>'draft']);
   $pin->update(['status'=>'draft']);
   $ids=$feeds->section($cat,$section,false,false)['stories']->pluck('id')->all();
   $this->assertNotContains($pin->id,$ids);
   $this->assertNotContains($latest->id,$ids);
   $this->assertNotContains($foreign->id,$ids);
   $this->assertNotContains($invalid->id,$ids);
   Article::visible()->whereNotNull('youtube_id')->toBase()->update(['status'=>'draft']);
   $this->assertSame(['id'=>'ManualVid01','article'=>null],$design->heroVideo($settings,false));
   $this->assertSame(['id'=>null,'article'=>null],$design->heroVideo(['hero_video_mode'=>'latest'],false));
  });
  $this->travelBack();
 }

 public function test_selection_crosses_candidate_chunks_and_handles_empty_results():void{
  $this->seed();
  $site=Website::firstOrFail();
  app(CurrentSite::class)->run($site,function(){
   $cat=Category::create(['slug'=>'video-chunks','name_ne'=>'Video','name_en'=>'Video']);
   $user=User::create(['name'=>'Video editor','email'=>'video-chunks@example.test','password'=>'test-password-123']);
   $q=fn()=>Article::visible()->where('category_id',$cat->id)->whereNotNull('youtube_id')->latest('published_at')->orderByDesc('id');
   $create=fn($i,$id)=>Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>'chunk-video-'.$i,'title'=>'Video','body'=>'Story','status'=>'published','published_at'=>now()->subMinutes($i),'youtube_id'=>$id]);
   $create(1,'RepeatVid01');$create(2,'RepeatVid01');$create(3,'invalid');$last=$create(4,'AnotherVid1');
   $service=app(\App\Editorial\HomepageVideoSelection::class);
   $this->assertSame(['RepeatVid01','AnotherVid1'],$service->choose($q(),2,null,2)->pluck('youtube_id')->all());
   $this->assertSame([$last->id],$service->choose($q()->whereKey($last->id),5,null,2)->pluck('id')->all());
   $this->assertCount(0,$service->choose($q()->whereKey(-1),5,null,2));
  });
 }
}
