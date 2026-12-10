<?php
namespace Tests\Feature;

use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublisherAnalyticsDashboardTest extends TestCase{
 use RefreshDatabase;
 public function test_publication_timeline_and_lifetime_counters_are_tenant_scoped():void{
  $this->seed();
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other publisher','domain'=>'other-analytics.example.test','active'=>true]);
  $owner=User::create(['name'=>'Analytics owner','email'=>'analytics-owner@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  foreach([$site,$other] as $publisher){
   app(CurrentSite::class)->run($publisher,function()use($owner,$publisher,$site){
    $cat=Category::create(['slug'=>'analytics-test','name_ne'=>'समाचार','name_en'=>'Analytics test']);
    foreach([['recent',2,12,'published'],['older',40,20,'published'],['draft',1,90,'draft']] as [$slug,$age,$views,$status]){
     $a=Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>$slug,'title'=>($publisher->id===$site->id?'Local ':'Foreign ').$slug,'body'=>'Text','status'=>$status,'published_at'=>now()->subDays($age),'source_language'=>'ne']);
     $a->forceFill(['views'=>$views])->save();
    }
   });
  }
  $this->actingAs($owner)->get('http://'.$site->domain.'/newsroom/analytics?days=7')
   ->assertOk()->assertViewHas('published',1)->assertViewHas('allPublished',2)->assertViewHas('allViews',32)->assertViewHas('periodArticleViews',12)
   ->assertViewHas('timeline',fn($rows)=>count($rows)===7&&array_sum(array_column($rows,'count'))===1)
   ->assertSee('Publication trend')->assertSee('Local recent')->assertDontSee('Foreign recent');
  $this->get('http://'.$site->domain.'/newsroom/analytics?days=90')
   ->assertOk()->assertViewHas('published',2)->assertViewHas('timeline',fn($rows)=>count($rows)===13&&array_sum(array_column($rows,'count'))===2);
 }
}
