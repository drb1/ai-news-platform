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
  $this->get($root.'/news/bilingual-approved')->assertOk()->assertSee('१ मिनेट पढाइ')->assertDontSee('class="article-byline-date"',false)->assertDontSee('article-category-label',false);
  $this->get($root.'/en/news/bilingual-approved')->assertOk()->assertSee('Approved English body.')->assertSee('1 min read')->assertSee('class="page-scroll-progress"',false)->assertSee('property="og:image"',false)->assertSee('name="twitter:image"',false)->assertSee($root.'/news/bilingual-approved/image',false)->assertSee('data-share-url="'.$root.'/en/news/bilingual-approved"',false)->assertSee('Share on Facebook')->assertSee('Share on WhatsApp')->assertDontSee('Newsroom ↗')->assertDontSee('Translated edition.');
  foreach(['ne'=>'स्वीकृत नेपाली शीर्षक','en'=>'Approved English headline'] as $edition=>$title){
   $expected=$root.($edition==='en'?'/en':'').'/news/bilingual-approved';
   $response=$this->get($expected,['User-Agent'=>'facebookexternalhit/1.1'])->assertOk();
   $dom=new \DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(),LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);$xpath=new \DOMXPath($dom);
   $meta=function(string $property)use($xpath):string{$nodes=$xpath->query('//meta[@property="'.$property.'"]');$this->assertSame(1,$nodes->length,$property);return $nodes->item(0)->getAttribute('content');};
   $this->assertSame($expected,$meta('og:url'));$this->assertSame($title,$meta('og:title'));$this->assertSame('article',$meta('og:type'));
   $this->assertSame($expected,$xpath->query('//link[@rel="canonical"]')->item(0)->getAttribute('href'));
   $image=$meta('og:image');$this->assertStringStartsWith($root.'/news/bilingual-approved/share-image/'.$edition.'.jpg?v=',$image);
   $this->assertSame('image/jpeg',$meta('og:image:type'));$this->assertSame('1200',$meta('og:image:width'));$this->assertSame('630',$meta('og:image:height'));
   $this->assertSame($image,$xpath->query('//meta[@name="twitter:image"]')->item(0)->getAttribute('content'));
   $this->assertSame($title,$xpath->query('//meta[@name="twitter:title"]')->item(0)->getAttribute('content'));
   if(extension_loaded('gd')&&function_exists('imagewebp')){
    $preview=$this->get($image)->assertOk()->assertHeader('Content-Type','image/jpeg');$size=getimagesizefromstring($preview->getContent());
    $this->assertSame([1200,630,IMAGETYPE_JPEG],array_slice($size,0,3));
    $this->get($image,['If-None-Match'=>$preview->headers->get('ETag')])->assertStatus(304);
   }
  }
  $this->get($root.'/robots.txt')->assertOk()->assertSee("User-agent: *\nDisallow: /",false)->assertSee('User-agent: facebookexternalhit',false)->assertSee('Allow: /en/news/',false);
  $this->get($root.'/news/bilingual-pending/share-image/en.jpg')->assertNotFound();
  $this->get($root.'/news/bilingual-stale/share-image/en.jpg')->assertNotFound();
  $this->get($root.'/news/bilingual-approved/image')->assertStatus(extension_loaded('gd')&&function_exists('imagewebp')?200:503);
  app(CurrentSite::class)->run($site,fn()=>$a->outputs()->where('kind','translation')->firstOrFail()->update(['approved_at'=>null]));
  $this->get($root.'/en')->assertOk()->assertDontSee('Approved English headline');
  $this->get($root.'/news/bilingual-approved/share-image/en.jpg')->assertNotFound();
  app(CurrentSite::class)->run($site,fn()=>$a->forceFill(['legacy_id'=>987654,'legacy_data'=>['source'=>'wordpress','permalink'=>'https://old.example.test/archives/987654']])->save());
  $this->get($root.'/archives/987654')->assertOk()->assertSee('property="og:url" content="'.$root.'/archives/987654"',false)->assertSee('data-share-url="'.$root.'/archives/987654"',false);
  app(CurrentSite::class)->run($site,fn()=>$a->update(['status'=>'draft']));
  $this->get($root.'/news/bilingual-approved/share-image/ne.jpg')->assertNotFound();
 }
}