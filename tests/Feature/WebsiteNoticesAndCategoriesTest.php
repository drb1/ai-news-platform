<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,WebsiteNotice,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
