<?php
namespace Tests\Feature;

use App\Models\{Advertisement,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SponsorshipReportingTest extends TestCase{
 use RefreshDatabase;
 public function test_click_beacon_and_daily_metrics_respect_privacy_and_tenant_scope():void{
  $this->seed();Storage::fake('local');
  $site=Website::firstOrFail();$site->update(['active'=>true]);
  $owner=User::create(['name'=>'Campaign owner','email'=>'sponsorship-owner@example.test','password'=>'test-password-123456','role'=>'editor']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $ad=app(CurrentSite::class)->run($site,function()use($site,$owner){
   $path='sites/'.$site->id.'/library/creative.png';
   $asset=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Creative','path'=>$path]);
   return Advertisement::create(['name'=>'Campaign','media_asset_id'=>$asset->id,'placement'=>'home_top','destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
  });
  $base='http://'.$site->domain;
  $this->postJson($base.'/metrics/ad/'.$ad->id.'/impression')->assertNoContent();
  $this->postJson($base.'/metrics/ad/'.$ad->id.'/click')->assertNoContent();
  $this->postJson($base.'/metrics/ad/'.$ad->id.'/impression',[],['Sec-GPC'=>'1'])->assertNoContent();
  $this->postJson($base.'/metrics/ad/'.$ad->id.'/click',[],['DNT'=>'1'])->assertNoContent();
  $this->assertDatabaseHas('advertisements',['id'=>$ad->id,'impressions'=>1,'clicks'=>1]);
  $this->assertDatabaseHas('advertisement_daily_metrics',['website_id'=>$site->id,'advertisement_id'=>$ad->id,'day'=>now('UTC')->toDateString(),'impressions'=>1,'clicks'=>1]);
  $this->actingAs($owner)->withSession(['publisher_session_version'=>(int)$owner->session_version])->get($base.'/newsroom/sponsorship/reports/'.$ad->id)->assertOk();
  $this->post($base.'/newsroom/sponsorship/reports/'.$ad->id.'/share')->assertRedirect();
  $url=session('report_link');$this->assertIsString($url);
  $this->get($url)->assertOk()->assertSee('Campaign');
  $this->post($base.'/newsroom/sponsorship/reports/'.$ad->id.'/share',['revoke'=>'1'])->assertRedirect();
  $this->get($url)->assertNotFound();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'domain'=>'other-campaign.example.test','name'=>'Other','active'=>true]);
  $this->postJson('http://'.$other->domain.'/metrics/ad/'.$ad->id.'/click')->assertNotFound();
 }
}
