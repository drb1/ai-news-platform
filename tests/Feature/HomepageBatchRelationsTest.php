<?php
namespace Tests\Feature;

use App\Models\{Website,Category,User,Article,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HomepageBatchRelationsTest extends TestCase{
 use RefreshDatabase;
 public function test_batch_hydration_keeps_feed_content_and_reduces_queries():void{
  $this->seed();
  $site=Website::firstOrFail();
  $author=User::create(['name'=>'Shared feed author','email'=>'batch-feed@example.test','password'=>'testing-password-123']);
  app(CurrentSite::class)->run($site,function()use($author){
   $sections=[];
   foreach(Category::orderBy('id')->limit(8)->get() as $category){
    $sections[]=['category_id'=>$category->id,'layout'=>'grid4','title'=>$category->name_ne,'title_en'=>$category->name_en];
    for($i=0;$i<3;$i++)Article::create(['category_id'=>$category->id,'user_id'=>$author->id,'slug'=>'batch-'.$category->id.'-'.$i,'title'=>'Batch marker '.$category->id.' '.$i,'body'=>'Article body','status'=>'published','published_at'=>now()->subMinutes($i+1)]);
   }
   $settings=array_replace(app(Design::class)->defaults(),['card_show_author'=>true,'card_show_category'=>true,'card_show_date'=>true,'sections'=>$sections]);
   WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
  });
  config(['lnn.public_feed_ttl'=>60]);
  $url='http://'.$site->domain.'/';
  $measure=function(bool $enabled)use($url){
   config(['lnn.homepage_batch_relations'=>$enabled]);
   $this->get($url)->assertOk();
   $db=DB::connection();$db->flushQueryLog();$db->enableQueryLog();
   try{
    $response=$this->get($url)->assertOk()->assertSee('Shared feed author');
    $queries=count($db->getQueryLog());
    preg_match_all('/Batch marker \d+ \d+/',(string)$response->getContent(),$markers);
    return [$queries,$markers[0]];
   }finally{$db->disableQueryLog();$db->flushQueryLog();}
  };
  [$before,$old]=$measure(false);
  [$after,$new]=$measure(true);
  $this->assertNotEmpty($old);
  $this->assertSame($old,$new,'Batching must preserve story selection and ordering.');
  $this->assertLessThan($before,$after,'Batching must reduce warm homepage queries.');
 }
}
