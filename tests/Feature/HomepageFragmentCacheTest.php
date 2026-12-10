<?php
namespace Tests\Feature;

use App\Editorial\PublicFeed;
use App\Models\{Advertisement,Article,Category,MediaAsset,ReaderAccount,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HomepageFragmentCacheTest extends TestCase{
 use RefreshDatabase;

 private function enable():void{
  config([
   'lnn.homepage_microcache'=>true,
   'lnn.homepage_microcache_ttl'=>5,
   'lnn.public_feed_cache_store'=>'redis',
   'cache.stores.redis'=>['driver'=>'array','serialize'=>false],
   'lnn.deployment_role'=>'production',
  ]);
  app('cache')->forgetDriver('redis');
 }

 private function story(Website $site,string $tag,string $language='ne'):Article{
  return app(CurrentSite::class)->run($site,function()use($tag,$language){
   $cat=Category::firstOrCreate(['slug'=>'fragment-news'],['name_ne'=>'News','name_en'=>'News']);
   $user=User::firstOrCreate(['email'=>'fragment-editor@example.test'],['name'=>'Editor','password'=>'test-password-123']);
   return Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>$tag,'title'=>$tag,'body'=>'Public news','status'=>'published','featured'=>true,'source_language'=>$language,'published_at'=>now()->subMinute()]);
  });
 }

 public function test_guest_cache_isolated_by_publisher_edition_and_session_and_invalidated_by_revision():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other fragment','domain'=>'other-fragment.example.test','active'=>true]);
  $a=$this->story($site,'UniqueFirstNepali');
  $this->story($site,'UniqueFirstEnglish','en');
  $this->story($other,'UniqueOtherNepali');
  $url='http://'.$site->domain;
  $this->withSession(['_token'=>str_repeat('A',40),'newsletter_notice'=>'Only first session']);
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSee('UniqueFirstNepali')->assertSee(str_repeat('A',40));
  $this->withSession(['_token'=>str_repeat('B',40),'newsletter_notice'=>'Only second session']);
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','HIT')->assertSee('UniqueFirstNepali')->assertSee(str_repeat('B',40))->assertDontSee(str_repeat('A',40))->assertDontSee('Only first session')->assertDontSee('UniqueOtherNepali');
  $this->get($url.'/en')->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSee('UniqueFirstEnglish')->assertDontSee('UniqueFirstNepali');
  $this->get('http://'.$other->domain.'/')->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSee('UniqueOtherNepali')->assertDontSee('UniqueFirstNepali');
  app(CurrentSite::class)->run($site,fn()=>$a->update(['status'=>'draft']));
  // Explicit revision rotation simulates the existing model after-commit hook.
  PublicFeed::invalidate($site->id);
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertDontSee('UniqueFirstNepali');
  $this->travel(6)->seconds();
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','MISS');
  $this->travelBack();
 }

 public function test_ads_are_rendered_live_on_hits_and_session_specific_requests_bypass():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();$this->story($site,'PublicFragmentStory');
  $ad=app(CurrentSite::class)->run($site,function(){
   $settings=array_replace(app(Design::class)->defaults(),['template'=>'lead','slots'=>['home_top']]);
   $design=WebsiteDesign::first();
   if($design)$design->update(['published'=>$settings]);
   else WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
   $user=User::where('email','fragment-editor@example.test')->firstOrFail();
   $media=MediaAsset::create(['user_id'=>$user->id,'path'=>'test/ad.png','name'=>'Live ad','alt_text'=>'LiveUniqueAdvertisement']);
   return Advertisement::create(['media_asset_id'=>$media->id,'name'=>'Live ad','placement'=>'home_top','destination'=>'https://example.test','starts_at'=>now()->subMinute(),'ends_at'=>now()->addMinute(),'active'=>true]);
  });
  $url='http://'.$site->domain;
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSee('LiveUniqueAdvertisement');
  app(CurrentSite::class)->run($site,fn()=>$ad->update(['active'=>false]));
  $this->get($url.'/')->assertOk()->assertHeader('X-Homepage-Cache','HIT')->assertDontSee('LiveUniqueAdvertisement')->assertDontSee('<!--home-ad:',false);
  $this->get($url.'/?page=1')->assertOk()->assertHeaderMissing('X-Homepage-Cache');
  $this->withSession(['reader.interests.'.$site->id.'.enabled'=>true]);
  $this->get($url.'/')->assertOk()->assertHeaderMissing('X-Homepage-Cache');
  $this->withSession(['reader.interests.'.$site->id.'.enabled'=>false]);
  $reader=app(CurrentSite::class)->run($site,fn()=>ReaderAccount::create(['provider'=>'google','provider_subject'=>'fragment-reader','name'=>'Private reader']));
  $this->actingAs($reader,'reader')->get($url.'/')->assertOk()->assertHeaderMissing('X-Homepage-Cache');
 }

 public function test_opt_in_diagnostics_report_fixed_skip_reason_without_request_data():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();
  $this->story($site,'DiagnosticPublicStory');
  $url='http://'.$site->domain.'/?page=1&private_probe=never-log-this';
  $log=\Illuminate\Support\Facades\Log::spy();
  $this->get($url)->assertOk()->assertHeaderMissing('X-Homepage-Cache');
  $log->shouldNotHaveReceived('info')->with('Homepage microcache diagnostic',\Mockery::any());
  config(['lnn.homepage_microcache_diagnostics'=>true]);
  $this->get($url)->assertOk()->assertHeaderMissing('X-Homepage-Cache');
  $log->shouldHaveReceived('info')->with('Homepage microcache diagnostic',[
   'website_id'=>$site->id,'route'=>'home','sapi'=>PHP_SAPI,'state'=>'SKIP','reason'=>'query_string',
  ])->once();
 }

 public function test_empty_apache_authorization_and_range_placeholders_do_not_skip_guest_cache():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();
  $this->story($site,'ApacheGuestStory');
  $url='http://'.$site->domain.'/';
  $empty=['HTTP_AUTHORIZATION'=>'','REDIRECT_HTTP_AUTHORIZATION'=>'','HTTP_RANGE'=>''];
  $this->call('GET',$url,[],[],[],$empty)->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSee('ApacheGuestStory');
  $this->call('GET',$url,[],[],[],$empty)->assertOk()->assertHeader('X-Homepage-Cache','HIT');
  foreach([
   ['HTTP_AUTHORIZATION'=>'Bearer fixture-not-a-credential'],
   ['HTTP_AUTHORIZATION'=>'Basic '.base64_encode('fixture:placeholder')],
   ['HTTP_AUTHORIZATION'=>'malformed'],
   ['REDIRECT_HTTP_AUTHORIZATION'=>'Bearer fixture-not-a-credential'],
   ['PHP_AUTH_USER'=>'fixture','PHP_AUTH_PW'=>'placeholder'],
   ['REMOTE_USER'=>'fixture'],
   ['HTTP_RANGE'=>'bytes=0-10'],
   ['HTTP_RANGE'=>'malformed'],
  ] as $server){
   $this->call('GET',$url,[],[],[],array_replace($empty,$server))->assertOk()->assertHeaderMissing('X-Homepage-Cache');
  }
  $this->call('GET',$url,[],[],[],$empty)->assertOk()->assertHeader('X-Homepage-Cache','HIT');
 }

 public function test_unavailable_store_fails_open():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();$this->story($site,'LiveFallbackStory');
  config(['cache.stores.redis'=>['driver'=>'missing-fragment-driver']]);
  app('cache')->forgetDriver('redis');
  $this->get('http://'.$site->domain.'/')->assertOk()->assertHeader('X-Homepage-Cache','BYPASS')->assertSee('LiveFallbackStory');
 }

 public function test_multiple_active_campaigns_in_custom_slot_remain_live_on_fragment_hits():void{
  $this->seed();$this->enable();
  $site=Website::firstOrFail();$other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other ad blocks','domain'=>'other-ad-blocks.example.test','active'=>true]);
  $this->story($site,'AdBlockStory');
  $id=str_repeat('a',24);$slot=\App\Themes\HomepageBuilder::customSlot($id);
  $create=function($site,$name,$options=[])use($slot){
   return app(CurrentSite::class)->run($site,function()use($site,$name,$slot,$options){
    $user=User::firstOrCreate(['email'=>'fragment-editor@example.test'],['name'=>'Editor','password'=>'test-password-123']);
    $asset=MediaAsset::create(['user_id'=>$user->id,'name'=>$name,'alt_text'=>$name,'path'=>'sites/'.$site->id.'/library/'.$name.'.png']);
    return Advertisement::create(array_replace(['media_asset_id'=>$asset->id,'name'=>$name,'placement'=>$slot,'destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subHour(),'ends_at'=>null],$options));
   });
  };
  $otherId=str_repeat('b',24);$otherSlot=\App\Themes\HomepageBuilder::customSlot($otherId);
  $first=$create($site,'FirstActiveCampaign',['additional_placements'=>[$otherSlot]]);$second=$create($site,'SecondActiveCampaign');
  $create($site,'PausedCampaign',['active'=>false]);$create($site,'FutureCampaign',['starts_at'=>now()->addHour()]);$create($site,'ExpiredCampaign',['ends_at'=>now()]);
  $create($other,'ForeignCampaign');
  app(CurrentSite::class)->run($site,function()use($slot,$id,$otherId,$otherSlot){
   $settings=array_replace(app(Design::class)->defaults(),['homepage_mode'=>'blocks','homepage_blocks'=>[['id'=>$id,'type'=>'ad','placement'=>$slot,'title'=>'','title_en'=>'Header 1'],['id'=>$otherId,'type'=>'ad','placement'=>$otherSlot,'title'=>'','title_en'=>'Header 2']]]);
   if($design=WebsiteDesign::first())$design->update(['published'=>$settings]);
   else WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1]);
  });
  $url='http://'.$site->domain.'/';
  $this->get($url)->assertOk()->assertHeader('X-Homepage-Cache','MISS')->assertSeeInOrder(['SecondActiveCampaign','FirstActiveCampaign'])->assertDontSee('PausedCampaign')->assertDontSee('FutureCampaign')->assertDontSee('ExpiredCampaign')->assertDontSee('ForeignCampaign');
  $html=$this->get($url)->assertOk()->assertHeader('X-Homepage-Cache','HIT')->assertSee('FirstActiveCampaign')->assertSee('SecondActiveCampaign')->getContent();
  $this->assertStringContainsString('href="https://example.test"',$html);
  $this->assertStringContainsString('data-click-url=',$html);
  $this->assertSame(2,substr_count($html,'alt="FirstActiveCampaign"'));
  $this->assertSame(1,substr_count($html,'alt="SecondActiveCampaign"'));
  $this->assertStringContainsString('data-ad-slot="'.$otherSlot.'"',$html);
  app(CurrentSite::class)->run($site,fn()=>$second->update(['active'=>false]));
  $this->get($url)->assertOk()->assertHeader('X-Homepage-Cache','HIT')->assertSee('FirstActiveCampaign')->assertDontSee('SecondActiveCampaign');
 }
}
