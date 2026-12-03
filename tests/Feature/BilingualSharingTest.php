<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class BilingualSharingTest extends TestCase {
 use RefreshDatabase;
 public function test_approved_current_translations_and_social_previews():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Bilingual Editor','email'=>'bilingual-editor@example.test','password'=>'test-password-123456']);
  Storage::fake('local');
  [$cat,$a]=app(CurrentSite::class)->run($site,function()use($owner,$site){
   $cat=Category::firstOrFail();
   $path='sites/'.$site->id.'/articles/share.jpg';Storage::disk('local')->put($path,file_get_contents(public_path('images/lnn-round-logo.webp')));
   $make=fn($slug,$title)=>Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>$slug,'title'=>$title,'body'=>'नमुना लेख','status'=>'published','published_at'=>now()->subMinute(),'image_path'=>$path]);
   $a=$make('bilingual-approved','स्वीकृत नेपाली शीर्षक');
   $a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'Approved English headline','body'=>'Approved English body.'],'approved_at'=>now()]);
   $b=$make('bilingual-pending','अनुवाद बाँकी');
   $b->outputs()->create(['kind'=>'translation','source_hash'=>$b->sourceHash(),'payload'=>['title'=>'Pending English headline','body'=>'Pending.']]);
   $c=$make('bilingual-stale','पुरानो शीर्षक');
   $c->outputs()->create(['kind'=>'translation','source_hash'=>$c->sourceHash(),'payload'=>['title'=>'Stale English headline','body'=>'Old.'],'approved_at'=>now()]);
   $c->update(['title'=>'नयाँ शीर्षक']);
   return [$cat,$a];
  });
  $root='http://'.$site->domain;
  $this->get($root.'/')->assertOk()->assertSee('lang="ne"',false)->assertSee('स्वीकृत नेपाली शीर्षक')->assertDontSee('Approved English headline');
  $this->get($root.'/en')->assertOk()->assertSee('lang="en"',false)->assertSee('Approved English headline')->assertDontSee('Pending English headline')->assertDontSee('Stale English headline')->assertDontSee('स्वीकृत नेपाली शीर्षक')->assertSee('/en/news/bilingual-approved',false);
  $this->get($root.'/en/category/'.$cat->slug)->assertOk()->assertSee('Approved English headline')->assertDontSee('Pending English headline');
  $this->get($root.'/en/search?q=Approved')->assertOk()->assertSee('Approved English headline');
  $this->get($root.'/en/news/bilingual-stale')->assertNotFound();
  $this->get($root.'/en/news/bilingual-pending')->assertNotFound();
  $this->get($root.'/news/bilingual-approved')->assertOk()->assertSee('१ मिनेट पढाइ')->assertSee('class="article-byline-date"',false);
  $this->get($root.'/en/news/bilingual-approved')->assertOk()->assertSee('Approved English body.')->assertSee('1 min read')->assertSee('class="page-scroll-progress"',false)->assertSee('property="og:image"',false)->assertSee('name="twitter:image"',false)->assertSee($root.'/news/bilingual-approved/image',false)->assertSee('data-share-url="'.$root.'/en/news/bilingual-approved"',false)->assertSee('Share on Facebook')->assertSee('Share on WhatsApp')->assertDontSee('Newsroom ↗');
  $this->get($root.'/news/bilingual-approved/image')->assertStatus(extension_loaded('gd')&&function_exists('imagewebp')?200:503);
  app(CurrentSite::class)->run($site,fn()=>$a->outputs()->where('kind','translation')->firstOrFail()->update(['approved_at'=>null]));
  $this->get($root.'/en')->assertOk()->assertDontSee('Approved English headline');
 }
}