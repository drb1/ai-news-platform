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
  config(['lnn.openai_key'=>'fake']);$payload=['title'=>'नेपाली शीर्षक','segments'=>['segment_3'=>'अन्तिम अनुच्छेद','segment_1'=>'उपशीर्षक','segment_2'=>'पहिलो अनुच्छेद'],'summary_points'=>['एक','दुई','तीन']];
  Http::fake(['https://api.openai.com/v1/responses'=>Http::response(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($payload)]]]]])]);
  $this->post($root.'/newsroom/articles/'.$a->id.'/ai/translation')->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('article_id',$a->id)->firstOrFail());
  (new GenerateNewsAi($site->id,$job->id))->handle();
  Http::assertSent(function($request){$schema=$request['text']['format']['schema']['properties']['segments'];return $schema['type']==='object'&&$schema['required']===['segment_1','segment_2','segment_3']&&$schema['additionalProperties']===false;});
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

 public function test_legacy_nepali_translation_upgrade_preserves_previous_result_on_failure():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'legacy-layout@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  [$article,$old]=app(CurrentSite::class)->run($site,function()use($owner){
   $a=Article::create(['user_id'=>$owner->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'legacy-layout','title'=>'नेपाली शीर्षक','body'=>'<h2>शीर्षक</h2><p><strong>समाचार</strong></p>','body_format'=>'html','status'=>'published','published_at'=>now()]);
   $o=$a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'Old translation','body'=>'Old text'],'approved_at'=>now()]);return [$a,$o];
  });
  $root='http://'.$site->domain;$url=$root.'/newsroom/articles/'.$article->id.'/ai/translation';config(['lnn.openai_key'=>'fake']);$this->actingAs($owner);
  $this->get($root.'/newsroom/articles/'.$article->id.'/edit')->assertOk()->assertSee('Regenerate with original formatting');
  Http::fake(['https://api.openai.com/v1/responses'=>Http::sequence()->push(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['title'=>'New','segments'=>['Wrong count'],'summary_points'=>['One','Two','Three']])]]]]])->push(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['title'=>'New translation','segments'=>['Heading','News'],'summary_points'=>['One','Two','Three']])]]]]])]);
  $this->post($url,['replace_legacy'=>1])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('article_id',$article->id)->latest('id')->firstOrFail());
  (new GenerateNewsAi($site->id,$job->id,true))->handle();
  $this->assertDatabaseHas('ai_usages',['id'=>$job->id,'status'=>'failed','error_code'=>'translation_layout_mismatch']);
  $this->get($root.'/en/news/'.$article->slug)->assertOk()->assertSee('Old translation');
  $this->post($url,['replace_legacy'=>1])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('article_id',$article->id)->latest('id')->firstOrFail());
  (new GenerateNewsAi($site->id,$job->id,true))->handle();
  $this->assertDatabaseHas('ai_usages',['id'=>$job->id,'status'=>'generated']);
  $this->get($root.'/en/news/'.$article->slug)->assertOk()->assertSee('Old translation');
  $version=app(CurrentSite::class)->run($site,fn()=>\App\Http\Controllers\TranslationEditController::version($old->fresh()));
  $this->post($root.'/newsroom/articles/'.$article->id.'/outputs/'.$old->id.'/approve',['pending_version'=>$version])->assertRedirect();
  $this->get($root.'/en/news/'.$article->slug)->assertOk()->assertSee('New translation')->assertSee('<strong>News</strong>',false);
 }

 public function test_keyed_segments_are_reassembled_in_source_order_and_missing_ids_rejected():void{
  $a=new Article(['body'=>'<p>One <strong>Two</strong></p><p>Three</p>','body_format'=>'html']);
  $layout=new TranslationLayout($a);
  $this->assertSame(['segment_1','segment_2','segment_3'],$layout->responseSchema()['required']);
  $this->assertSame('<p>एक <strong>दुई</strong></p><p>तीन</p>',$layout->renderResponse(['segment_3'=>'तीन','segment_1'=>'एक','segment_2'=>'दुई']));
  $this->expectExceptionMessage('translation_layout_mismatch');
  (new TranslationLayout($a))->renderResponse(['segment_1'=>'एक','segment_3'=>'तीन']);
 }
}
