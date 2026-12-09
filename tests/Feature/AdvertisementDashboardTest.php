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
}
