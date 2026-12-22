<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CategoryGridTest extends TestCase {
 use RefreshDatabase;
 public function test_category_grid_shorts_metadata_and_five_demo_ad_slots():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Grid Editor','email'=>'grid-editor@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $category=app(CurrentSite::class)->run($site,function()use($owner){
   $cat=Category::firstOrFail();
   for($i=1;$i<=12;$i++){
    $article=Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'grid-'.$i,'title'=>'Grid story '.$i,'body'=>'Fixture','status'=>'published','published_at'=>now()->subMinutes($i),'author_name'=>'Test Byline','youtube_id'=>'abcdefghijk']);
    $article->forceFill(['is_demo'=>true])->save();
   }
   $settings=array_replace(app(Design::class)->defaults(),['card_show_author'=>true,'card_show_category'=>true,'card_show_date'=>true,'sections'=>[['category_id'=>$cat->id,'layout'=>'shorts','title'=>'Short videos']]]);
   unset($settings['category_slots']); // Verify compatibility with an older saved design.
   WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1]);
   return $cat;
  });
  $this->app->instance('env','local');
  $response=$this->get('http://'.$site->domain.'/category/'.$category->slug);
  $response->assertOk()->assertSee('class="lead-menubar"',false)->assertSee('class="mobile-menu-toggle"',false)->assertDontSee('class="site-menu"',false)->assertDontSee('shorts-listing')->assertDontSee('short-card')->assertSee('Test Byline')->assertSee('data-reveal',false);
  $response->assertSeeInOrder(['data-ad-slot="category_top"','Grid story 1','data-ad-slot="category_middle"','Grid story 7','data-ad-slot="category_bottom_1"','data-ad-slot="category_bottom_2"','data-ad-slot="category_bottom_3"'],false);
  $this->assertSame(2,substr_count($response->getContent(),'class="category-card-grid"'));
  $this->assertSame(5,substr_count($response->getContent(),'data-ad-slot="category_'));
  $this->get('http://'.$site->domain.'/')->assertOk()->assertDontSee('short-card')->assertSee('Test Byline');
  $this->app->instance('env','testing');
  $this->get('http://'.$site->domain.'/category/'.$category->slug)->assertOk()->assertDontSee('data-ad-slot="category_',false)->assertDontSee('Grid story 1');
 }
}
