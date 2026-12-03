<?php
namespace Tests\Feature;
use App\Editorial\{TranslationLayout,ArticleBlocks};
use App\Models\{Article,Category,MediaAsset,Website,User,AiUsage};
use App\Tenancy\CurrentSite;
use App\Jobs\GenerateNewsAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
final class TwoWayTranslationTest extends TestCase{
 use RefreshDatabase;
 public function test_translation_keeps_source_markup_and_escapes_provider_text():void{
  $article=new Article(['title'=>'Original','body_format'=>'html','body'=>'<h2>Heading</h2><p>Hello <strong>world</strong> <a href="https://example.com">link</a></p><ul><li>One</li><li><em>Two</em></li></ul>']);
  $layout=new TranslationLayout($article);
  $this->assertSame(['Heading','Hello ','world','link','One','Two'],$layout->segments());
  $html=$layout->render(['शीर्षक','नमस्कार','संसार','लिङ्क','एक','<script>दुई</script>']);
  $this->assertStringContainsString('<h2>शीर्षक</h2>',$html);
  $this->assertStringContainsString('<strong>संसार</strong>',$html);
  $this->assertStringContainsString('href="https://example.com"',$html);
  $this->assertStringContainsString('<em>&lt;script&gt;दुई&lt;/script&gt;</em>',$html);
  $this->assertStringNotContainsString('<script>',$html);
 }
 public function test_translation_rejects_changed_segment_count():void{
  $a=new Article(['body'=>'<p>One</p><p>Two</p>','body_format'=>'html']);$this->expectExceptionMessage('translation_layout_mismatch');(new TranslationLayout($a))->render(['One']);
 }
 public function test_english_original_can_publish_before_nepali_translation_and_preserve_images():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'two-way-owner@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  [$cat,$asset]=app(CurrentSite::class)->run($site,fn()=>[Category::firstOrFail(),MediaAsset::create(['user_id'=>$owner->id,'name'=>'Shared image','path'=>'sites/'.$site->id.'/library/test.webp'])]);
  $root='http://'.$site->domain;$this->actingAs($owner)->post($root.'/newsroom/articles',['title'=>'English original headline','source_language'=>'en','body_format'=>'html','body'=>'<h2>Heading</h2><p><strong>First paragraph</strong></p><p>Last paragraph</p>','category_id'=>$cat->id,'status'=>'published','inline_media'=>[['asset_id'=>$asset->id,'after'=>2,'caption'=>'नेपाली तस्बिर','caption_en'=>'English photo']]])->assertRedirect();
  $a=app(CurrentSite::class)->run($site,fn()=>Article::where('title','English original headline')->firstOrFail());
  $this->get($root.'/en/news/'.$a->slug)->assertOk()->assertSee('English original headline')->assertSeeInOrder(['First paragraph','English photo','Last paragraph']);
  $this->get($root.'/news/'.$a->slug)->assertNotFound();
  config(['lnn.openai_key'=>'fake']);$payload=['title'=>'नेपाली शीर्षक','segments'=>['उपशीर्षक','पहिलो अनुच्छेद','अन्तिम अनुच्छेद'],'summary_points'=>['एक','दुई','तीन']];
  Http::fake(['https://api.openai.com/v1/responses'=>Http::response(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($payload)]]]]])]);
  $this->post($root.'/newsroom/articles/'.$a->id.'/ai/translation')->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('article_id',$a->id)->firstOrFail());
  (new GenerateNewsAi($site->id,$job->id))->handle();
  $out=app(CurrentSite::class)->run($site,fn()=>$a->outputs()->where('kind','translation')->firstOrFail());
  $this->assertSame('ne',$out->payload['language']);$this->assertStringContainsString('<strong>पहिलो अनुच्छेद</strong>',$out->payload['body_html']);
  $this->get($root.'/news/'.$a->slug)->assertNotFound();
  $this->post($root.'/newsroom/articles/'.$a->id.'/outputs/'.$out->id.'/approve')->assertRedirect();
  $this->get($root.'/news/'.$a->slug)->assertOk()->assertSee('नेपाली शीर्षक')->assertSeeInOrder(['पहिलो अनुच्छेद','नेपाली तस्बिर','अन्तिम अनुच्छेद']);
  $this->get($root.'/en/search?q=English')->assertOk()->assertSee('English original headline');
  $this->get($root.'/search?q='.urlencode('नेपाली शीर्षक'))->assertOk()->assertSee('नेपाली शीर्षक');
  $this->get($root.'/news-sitemap.xml')->assertOk()->assertSee('/en/news/'.$a->slug)->assertSee('/news/'.$a->slug);
  $types=app(CurrentSite::class)->run($site,function()use($a){$fresh=Article::findOrFail($a->id);$builder=app(ArticleBlocks::class);return array_map(fn($en)=>array_column($builder->build($fresh,$fresh->editionBody($en),$en),'type'),[false,true]);});
  $this->assertSame($types[0],$types[1]);
 }
}