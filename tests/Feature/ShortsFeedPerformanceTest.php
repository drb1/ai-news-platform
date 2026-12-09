<?php
namespace Tests\Feature;

use App\Editorial\ShortsFeed;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ShortsFeedPerformanceTest extends TestCase{
 use RefreshDatabase;
 public function test_bounded_union_preserves_legacy_rules_order_and_visibility():void{
  $this->seed();
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other','domain'=>'shorts-other.test','active'=>true]);
  $user=User::create(['name'=>'Shorts author','email'=>'shorts-perf@example.test','password'=>'test-password-123456']);
  $ctx=app(CurrentSite::class);
  $stamp=now()->subHour();
  $ctx->run($other,function()use($user,$stamp){
   $cat=Category::create(['slug'=>'shorts','name_ne'=>'Shorts','name_en'=>'Shorts']);
   Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>'other-short','title'=>'Other short','body'=>'Other','status'=>'published','published_at'=>$stamp,'is_short'=>true]);
  });
  $ctx->run($site,function()use($user,$stamp){
   $regular=Category::where('slug','uk')->firstOrFail();
   $shorts=Category::firstOrCreate(['slug'=>'shorts'],['name_ne'=>'Shorts','name_en'=>'Shorts']);
   $legacy=Category::firstOrCreate(['slug'=>'demo-shorts'],['name_ne'=>'Legacy','name_en'=>'Legacy']);
   $make=function($slug,$attrs=[],$extra=[])use($regular,$user,$stamp){
    $a=Article::create(array_replace(['category_id'=>$regular->id,'user_id'=>$user->id,'slug'=>$slug,'title'=>$slug,'body'=>'Story','status'=>'published','published_at'=>$stamp],$attrs));
    if($extra)$a->forceFill($extra)->save();
    return $a;
   };
   $make('regular-news');
   $make('explicit-short',['is_short'=>true]);
   $make('legacy-marker',[],['demo_media_type'=>'shorts']);
   $make('category-video',['category_id'=>$shorts->id,'youtube_id'=>'abcdefghijk']);
   $make('legacy-category-video',['category_id'=>$legacy->id,'youtube_id'=>'abcdefghijk']);
   $make('overlapping-rules',['category_id'=>$shorts->id,'youtube_id'=>'abcdefghijk','is_short'=>true],['demo_media_type'=>'shorts']);
   $make('short-category-without-video',['category_id'=>$shorts->id]);
   $make('draft-short',['is_short'=>true,'status'=>'draft']);
   $make('future-short',['is_short'=>true,'published_at'=>now()->addDay()]);
   $make('demo-hidden',['is_short'=>true],['is_demo'=>true]);
   for($i=0;$i<8;$i++)$make('older-short-'.$i,['is_short'=>true,'published_at'=>$stamp->copy()->subMinutes($i+1)]);
   $feed=app(ShortsFeed::class);
   foreach([1,4,12,60] as $limit){
    $expected=Article::visible()->shorts()->latest('published_at')->orderByDesc('id')->limit($limit)->pluck('id')->all();
    $actual=$feed->candidates($limit)->pluck('id')->all();
    $this->assertSame(array_map('intval',$expected),array_map('intval',$actual));
    $this->assertSame(array_map('intval',$actual),array_map('intval',array_values(array_unique($actual))));
   }
   config(['lnn.public_feed_ttl'=>60]);
   $first=$feed->rows(false,4);
   $this->assertCount(4,$first);
   $removed=$first->first();
   Article::whereKey($removed->id)->toBase()->update(['status'=>'draft']);
   $this->assertNotContains($removed->id,$feed->rows(false,4)->pluck('id')->all());
   config(['lnn.public_feed_ttl'=>0]);
   $this->assertSame(Article::visible()->shorts()->latest('published_at')->orderByDesc('id')->limit(4)->pluck('id')->all(),$feed->rows(true,4)->pluck('id')->all());
  });
 }
}
