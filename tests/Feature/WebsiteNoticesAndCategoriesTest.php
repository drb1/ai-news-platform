<?php
namespace Tests\Feature;
use App\Models\{Article,Category,MediaAsset,Website,WebsiteNotice,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class WebsiteNoticesAndCategoriesTest extends TestCase{
 use RefreshDatabase;
 public function test_public_notices_are_ranked_live_and_tenant_scoped():void{
  $this->seed();$site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other site','domain'=>'other-notices.example.test','active'=>true]);
  app(CurrentSite::class)->run($site,function(){
   WebsiteNotice::create(['title'=>'Second','rank'=>2,'active'=>true]);
   WebsiteNotice::create(['title'=>'First','rank'=>1,'active'=>true,'link_url'=>'https://example.com']);
   WebsiteNotice::create(['title'=>'Disabled','rank'=>1,'active'=>false]);
   WebsiteNotice::create(['title'=>'Future','rank'=>1,'active'=>true,'starts_at'=>now()->addDay()]);
   WebsiteNotice::create(['title'=>'Expired','rank'=>1,'active'=>true,'ends_at'=>now()->subDay()]);
  });
  app(CurrentSite::class)->run($other,fn()=>WebsiteNotice::create(['title'=>'Foreign','rank'=>1,'active'=>true]));
  $this->getJson('http://'.$site->domain.'/website-notices')->assertOk()->assertJsonCount(2,'notices')->assertJsonPath('notices.0.title','First')->assertJsonPath('notices.1.title','Second');
  $this->getJson('http://'.$other->domain.'/website-notices')->assertOk()->assertJsonCount(1,'notices')->assertJsonPath('notices.0.title','Foreign');
  $this->get('http://'.$site->domain.'/newsroom/notices')->assertRedirect();
 }
 public function test_public_notice_image_and_destination_are_available_to_the_image_modal():void{
  $this->seed();Storage::fake('local');$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Notice owner','email'=>'notice-owner@example.test','password'=>'test-password-123456']);
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $path='sites/'.$site->id.'/library/notice.webp';
   Storage::disk('local')->put($path,file_get_contents(public_path('images/lnn-round-logo.webp')));
   $media=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Notice image','path'=>$path]);
   WebsiteNotice::create(['title'=>'Photo notice','media_asset_id'=>$media->id,'rank'=>1,'active'=>true,'link_url'=>'https://example.test/notice']);
  });
  $url='http://'.$site->domain;
  $response=$this->getJson($url.'/website-notices')->assertOk()->assertJsonCount(1,'notices')->assertJsonPath('notices.0.title','Photo notice')->assertJsonPath('notices.0.link','https://example.test/notice');
  $this->assertNotEmpty($image=$response->json('notices.0.image'));
  $this->get($url.$image)->assertOk();
  $this->get($url.'/')->assertOk()->assertSee('id="opening-notices-template"',false)->assertSee('data-notice-close',false)->assertDontSee('data-notice-next',false);
 }
 public function test_additional_category_is_included_without_duplicating_primary():void{
  $this->seed();$site=Website::firstOrFail();$user=User::create(['name'=>'Test','email'=>'multi-category-test@example.test','password'=>'test-password-123456']);
  app(CurrentSite::class)->run($site,function()use($user){
   $first=Category::firstOrFail();$second=Category::create(['slug'=>'extra-category-test','name_ne'=>'अतिरिक्त','name_en'=>'Extra category']);
   $a=Article::create(['category_id'=>$first->id,'additional_category_ids'=>[(int)$first->id,(int)$second->id],'user_id'=>$user->id,'slug'=>'multi-category-test','title'=>'Multiple categories','body'=>'Story body','status'=>'published','published_at'=>now()->subMinute()]);
   $this->assertSame(1,Article::inCategory($first->id)->whereKey($a->id)->count());
   $this->assertSame(1,Article::inCategory($second->id)->whereKey($a->id)->count());
   $this->assertSame([$first->id,$second->id],$a->fresh()->additional_category_ids);
  });
  $this->get('http://'.$site->domain.'/category/extra-category-test')->assertOk()->assertSee('Multiple categories');
 }
}
