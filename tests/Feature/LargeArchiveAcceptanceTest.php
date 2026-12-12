<?php
namespace Tests\Feature;

use App\Models\{Article,Category,Organisation,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class LargeArchiveAcceptanceTest extends TestCase{
 use RefreshDatabase;
 private function publisher(string $slug,User $owner):array{
  $org=Organisation::create(['name'=>$slug.' news','slug'=>$slug]);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>$org->name,'domain'=>$slug.'.example.test','active'=>true]);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $cat=app(CurrentSite::class)->run($site,fn()=>Category::create(['slug'=>'archive','name_ne'=>'अभिलेख','name_en'=>'Archive']));
  return [$site,$cat];
 }
 private function row(Website $site,Category $cat,User $owner,int $i,array $overrides=[]):array{
  $en=$i%5===0;
  $title=$en?'Archive English story '.$i:'अभिलेख समाचार '.$i;
  $row=array_replace(['website_id'=>$site->id,'category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'archive-'.$i,'title'=>$title,'body'=>'Synthetic news archive body.','body_format'=>'plain','source_language'=>$en?'en':'ne','status'=>'published','published_at'=>now()->subDays(30)->addSeconds($i),'created_at'=>now(),'updated_at'=>now(),'is_demo'=>false,'is_short'=>false,'featured'=>false,'legacy_id'=>null,'legacy_data'=>null],$overrides);
  $row['current_source_hash']=(new Article(['title'=>$row['title'],'body'=>$row['body'],'body_format'=>$row['body_format'],'source_language'=>$row['source_language']]))->sourceHash();
  return $row;
 }
 public function test_large_archive_pagination_bilingual_search_sitemaps_and_tenant_isolation():void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.deployment_role'=>'staging','lnn.public_feed_ttl'=>60,'lnn.semantic_enabled'=>false,'remote.mode'=>false]);
  Http::preventStrayRequests();
  $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00','UTC'));
  $owner=User::create(['name'=>'Archive author','email'=>'archive-test@example.test','password'=>'fixture-password-123']);
  [$a,$ac]=$this->publisher('archive-alpha',$owner);
  [$b,$bc]=$this->publisher('archive-beta',$owner);
  // Bulk insert in bounded chunks. Explicit tenant IDs and source hashes reproduce imported rows.
  $batch=[];
  for($i=1;$i<=25001;$i++){
   $extra=$i>24995?['published_at'=>now()->subMinutes(25002-$i)]:[];
   if($i===1)$extra+=['legacy_id'=>123456,'legacy_data'=>json_encode(['source'=>'wordpress','permalink'=>'https://archive-alpha.example.test/archives/123456'])];
   $batch[]=$this->row($a,$ac,$owner,$i,$extra);
   if(count($batch)===50){DB::table('articles')->insert($batch);$batch=[];}
  }
  if($batch)DB::table('articles')->insert($batch);
  $batch=[];
  for($i=1;$i<=1000;$i++){
   $batch[]=$this->row($b,$bc,$owner,$i,['title'=>'Beta private tenant marker '.$i]);
   if(count($batch)===50){DB::table('articles')->insert($batch);$batch=[];}
  }
  DB::table('articles')->insert([
   $this->row($a,$ac,$owner,25002,['status'=>'draft','title'=>'Hidden draft marker','published_at'=>now()->subMinute()]),
   $this->row($a,$ac,$owner,25003,['title'=>'Future story marker','published_at'=>now()->addDay()]),
   $this->row($a,$ac,$owner,25004,['title'=>'Demo story marker','is_demo'=>true,'published_at'=>now()->subMinute()]),
   $this->row($a,$ac,$owner,25005,['title'=>'Short video marker','is_short'=>true,'published_at'=>now()->subMinute()]),
  ]);
  $this->assertDatabaseCount('articles',26005);
  $alpha='https://'.$a->domain;$beta='https://'.$b->domain;
  // Verify paginator totals and bounded result collections, independent of HTML layout.
  $this->get($alpha.'/')->assertOk()->assertViewHas('articles',fn($p)=>$p instanceof \Illuminate\Pagination\Paginator&&$p->hasMorePages()&&$p->count()===12)->assertDontSee('Beta private tenant marker')->assertDontSee('Hidden draft marker');
  $this->get($alpha.'/en')->assertOk()->assertViewHas('articles',fn($p)=>$p instanceof \Illuminate\Pagination\Paginator&&$p->hasMorePages()&&$p->count()===12);
  $this->get($alpha.'/?page=2')->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===20001&&$p->count()===12);
  $this->get($alpha.'/en?page=2')->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===5000&&$p->count()===12);
  $this->get($alpha.'/category/archive?page=834')->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===20001&&$p->count()===9);
  $this->get($alpha.'/en/category/archive?page=209')->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===5000&&$p->count()===8);
  $this->get($alpha.'/en/search?q='.urlencode('Archive English story 25000'))->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===1&&$p->first()->slug==='archive-25000');
  $this->get($alpha.'/search?q='.urlencode('अभिलेख समाचार 25001'))->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===1&&$p->first()->slug==='archive-25001');
  $this->get($alpha.'/search?q='.urlencode('Beta private tenant marker'))->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===0);
  $this->get($beta.'/search?q='.urlencode('Beta private tenant marker'))->assertOk()->assertViewHas('articles',fn($p)=>$p->total()===800);
  $this->get($alpha.'/news/archive-25002')->assertNotFound();
  $this->get($alpha.'/news/archive-25003')->assertNotFound();
  $this->get($alpha.'/news/archive-25004')->assertNotFound();
  $this->get($beta.'/news/archive-25001')->assertNotFound();
  $this->get($alpha.'/news/archive-1')->assertRedirect($alpha.'/archives/123456');
  $this->get($alpha.'/archives/123456')->assertOk()->assertSee('अभिलेख समाचार 1');
  $this->get($beta.'/archives/123456')->assertNotFound();
  // The sitemap splits 25,001 published stories into six pages, with only one
  // story on the sixth page. Hidden stories and foreign tenant URLs stay out.
  $index=$this->get($alpha.'/sitemap.xml')->assertOk()->getContent();
  $this->assertSame(7,substr_count($index,'<sitemap>'));
  $this->assertStringContainsString('/sitemap-6.xml',$index);
  $first=$this->get($alpha.'/sitemap-1.xml')->assertOk()->getContent();
  $this->assertSame(5000,substr_count($first,'<lastmod>'));
  $this->assertStringContainsString('/archives/123456</loc>',$first);
  $last=$this->get($alpha.'/sitemap-6.xml')->assertOk()->getContent();
  $this->assertSame(1,substr_count($last,'<lastmod>'));
  $this->assertStringContainsString('/news/archive-25001</loc>',$last);
  $this->assertStringNotContainsString('archive-beta.example.test',$first.$last);
  $this->get($alpha.'/sitemap-7.xml')->assertNotFound();
  $this->get($beta.'/sitemap-2.xml')->assertNotFound();
  $recent=$this->get($alpha.'/news-sitemap.xml')->assertOk()->getContent();
  $this->assertSame(6,substr_count($recent,'<news:news>'));
  $this->assertStringNotContainsString('Hidden draft marker',$recent);
  Http::assertNothingSent();
 }
}
