<?php
namespace Tests\Feature;

use App\Models\{Advertisement,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdvertisementDashboardTest extends TestCase
{
 use RefreshDatabase;

 public function test_owner_can_open_dashboard_and_filter_campaign_statuses():void
 {
  $this->seed();
  $site=Website::firstOrFail();
  $owner=User::create(['name'=>'Campaign owner','email'=>'ad-dashboard@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $url='http://'.$site->domain.'/newsroom/advertisements';
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('Advertisement management');
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $media=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Dashboard creative','path'=>'sites/'.$site->id.'/library/dashboard-ad.png']);
   $base=['media_asset_id'=>$media->id,'placement'=>'home_top','destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subHour(),'ends_at'=>null];
   foreach([
    'DashboardRunning'=>[],
    'DashboardScheduled'=>['starts_at'=>now()->addHour()],
    'DashboardPaused'=>['active'=>false],
    'DashboardExpired'=>['ends_at'=>now()->subMinute()],
   ] as $name=>$changes) Advertisement::create(array_replace($base,['name'=>$name],$changes));
   foreach(['running','scheduled','paused','expired'] as $status){
    $ad=Advertisement::query()->filterCampaignStatus($status)->sole();
    $this->assertSame($status,$ad->campaignStatus());
   }
  });
  $this->get($url)->assertOk()->assertSee('DashboardRunning')->assertSee('DashboardScheduled')->assertSee('DashboardPaused')->assertSee('DashboardExpired');
  foreach(['running'=>'DashboardRunning','scheduled'=>'DashboardScheduled','paused'=>'DashboardPaused','expired'=>'DashboardExpired'] as $status=>$name){
   $response=$this->get($url.'?status='.$status)->assertOk()->assertSee($name);
   $response->assertViewHas('ads',fn($ads)=>$ads->count()===1&&$ads->first()->name===$name);
  }
 }

 public function test_campaign_forms_and_media_picker_are_bounded_and_tenant_scoped():void
 {
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Picker owner','email'=>'picker-owner@example.test','password'=>'testing-password-123']);
  $editor=User::create(['name'=>'Picker editor','email'=>'picker-editor@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'editor']);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other media','domain'=>'other-media.example.test','active'=>true]);
  $foreign=app(CurrentSite::class)->run($other,fn()=>MediaAsset::create(['user_id'=>$owner->id,'name'=>'Picker foreign','path'=>'sites/'.$other->id.'/library/foreign.png']));
  $ad=app(CurrentSite::class)->run($site,function()use($site,$owner){
   for($i=1;$i<=25;$i++)$asset=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Picker local '.$i,'path'=>'sites/'.$site->id.'/library/'.$i.'.png']);
   return Advertisement::create(['media_asset_id'=>$asset->id,'placement'=>'home_top','name'=>'Picker campaign','destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subHour()]);
  });
  $url='http://'.$site->domain.'/newsroom/advertisements';
  $this->actingAs($editor)->getJson($url.'/media')->assertForbidden();
  $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('Picker local 1<',false)->assertDontSee('name="media_asset_id"',false);
  $this->get($url.'/create')->assertOk()->assertSee('Create campaign')->assertDontSee('Picker local 25');
  $this->get($url.'/'.$ad->id.'/edit')->assertOk()->assertSee('Picker local 25')->assertDontSee('Picker foreign');
  $this->getJson($url.'/media?q=Picker')->assertOk()->assertJsonCount(20,'items')->assertJsonPath('more',true)->assertJsonMissing(['id'=>$foreign->id]);
  $this->getJson($url.'/media?q=Picker&page=2')->assertOk()->assertJsonCount(5,'items')->assertJsonPath('more',false);
  $this->getJson($url.'/media?q=Picker+foreign')->assertOk()->assertJsonCount(0,'items');
  $this->post($url,['name'=>'Foreign asset campaign','placement'=>'home_top','media_asset_id'=>$foreign->id,'destination'=>'https://example.test','starts_at'=>now()->toDateTimeString()])->assertSessionHasErrors('media_asset_id');
 }

 public function test_one_campaign_can_be_saved_in_multiple_placements_and_filtered_without_duplicate_records():void
 {
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Placement owner','email'=>'placements-owner@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $asset=app(CurrentSite::class)->run($site,fn()=>MediaAsset::create(['user_id'=>$owner->id,'name'=>'Multi creative','path'=>'sites/'.$site->id.'/library/multi.png']));
  $url='http://'.$site->domain.'/newsroom/advertisements';
  $data=['name'=>'Multi-placement fixture','placements'=>['home_top','article_bottom'],'media_asset_id'=>$asset->id,'destination'=>'https://example.test','starts_at'=>now()->subMinute()->toDateTimeString(),'active'=>1];
  $this->actingAs($owner)->post($url,$data)->assertRedirect()->assertSessionHasNoErrors();
  $ad=app(CurrentSite::class)->run($site,fn()=>Advertisement::where('name',$data['name'])->sole());
  $this->assertSame($data['placements'],$ad->placementKeys());
  foreach($data['placements'] as $slot)$this->get($url.'?placement='.$slot)->assertOk()->assertViewHas('ads',fn($ads)=>$ads->count()===1&&$ads->first()->id===$ad->id);
  $this->get($url.'/'.$ad->id.'/edit')->assertOk()->assertSee('name="placements[]"',false);
  $this->post($url.'/'.$ad->id,array_replace($data,['placements'=>['home_top','home_top']]))->assertSessionHasErrors('placements.1');
  $this->post($url.'/'.$ad->id,array_replace($data,['placements'=>['hb_'.str_repeat('f',24)]]))->assertSessionHasErrors('placements.0');
  $this->post($url.'/'.$ad->id,array_replace($data,['placements'=>['article_bottom']]))->assertRedirect()->assertSessionHasNoErrors();
  app(CurrentSite::class)->run($site,function()use($ad){$this->assertSame(['article_bottom'],$ad->fresh()->placementKeys());});
 }
}
