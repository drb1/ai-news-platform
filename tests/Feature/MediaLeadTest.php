<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class MediaLeadTest extends TestCase {
 use RefreshDatabase;
 public function test_reference_layout_with_local_demo_content():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Demo editor','email'=>'theme-demo@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function()use($owner){
   $cat=Category::firstOrFail();
   $a=Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'demo-layout','title'=>'Demo layout story','body'=>'Fictional example','status'=>'published','published_at'=>now()->subMinute()]);
   $a->forceFill(['is_demo'=>true])->save();
   $settings=array_replace(app(Design::class)->defaults(),['accent'=>'#de1d3e','sections'=>[['category_id'=>$cat->id,'layout'=>'wide','title'=>'Featured section']],'slots'=>['home_top','home_after_1','home_after_1_extra']]);
   WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1]);
  });
  $this->app->instance('env','local');
  $this->get('http://'.$site->domain.'/')->assertOk()->assertSee('Demo layout story')->assertSee('DEMO ADVERTISEMENT')->assertSee('latest-carousel')->assertSee('block-wide')->assertSee('--red:#de1c3e',false)->assertDontSee('class="lead-nav"',false);
  $this->app->instance('env','testing');
  $this->get('http://'.$site->domain.'/')->assertOk()->assertDontSee('Demo layout story')->assertDontSee('DEMO ADVERTISEMENT');
 }
}