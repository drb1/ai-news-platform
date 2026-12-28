<?php
namespace Tests\Feature;
use App\Models\{Website,Organisation,User,Category,Article,MediaAsset,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class DesignTest extends TestCase {
 use RefreshDatabase;
 private function publisher():array{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'design-owner@example.test','password'=>'testing-password-123']);
  $editor=User::create(['name'=>'Editor','email'=>'design-editor@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'editor']);return [$site,$owner,$editor];
 }
 private function data(int $revision=0):array{return ['revision'=>$revision,'template'=>'lead','name'=>'Unique publisher brand','tagline'=>'A distinct news voice','accent'=>'#b4232b','header'=>'#142539','menu_mode'=>'all','slots'=>['home_top'],'show_date'=>1];}
 private function url(Website $s,string $path=''):string{return 'http://'.$s->domain.$path;}
 public function test_owner_draft_preview_and_publish_are_separate():void{
  [$s,$owner,$editor]=$this->publisher();$url=$this->url($s,'/newsroom/design');
  $this->actingAs($editor)->get($url)->assertForbidden();
  $this->actingAs($owner)->get($url)->assertOk();$this->post($url.'/draft',$this->data())->assertRedirect();
  $this->get($this->url($s,'/'))->assertDontSee('Unique publisher brand');
  $this->get($url.'/preview')->assertOk()->assertSee('Unique publisher brand')->assertHeader('X-Robots-Tag','noindex, nofollow');
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();$this->get($this->url($s,'/'))->assertSee('Unique publisher brand');
  $this->post($url.'/draft',$this->data(1))->assertStatus(409);
  $this->post($url.'/draft',array_replace($this->data(2),['name'=>'Unpublished change']))->assertRedirect();
  $this->post($url.'/reset',['revision'=>3])->assertRedirect();
  $this->get($url.'/preview')->assertDontSee('Unpublished change');
 }
 public function test_design_cannot_reference_foreign_tenant_media_or_categories():void{
  [$s,$owner]=$this->publisher();
  $org=Organisation::create(['name'=>'Other','slug'=>'other-design']);
  $other=Website::create(['organisation_id'=>$org->id,'name'=>'Other','domain'=>'other-design.example.test']);
  [$category,$media]=app(CurrentSite::class)->run($other,function()use($owner){return [Category::create(['slug'=>'other','name_ne'=>'Other','name_en'=>'Other']),MediaAsset::create(['user_id'=>$owner->id,'name'=>'Secret logo','path'=>'sites/other/secret.png'])];});
  $url=$this->url($s,'/newsroom/design/draft');
  $this->actingAs($owner)->post($url,$this->data()+['logo_id'=>$media->id,'menu'=>[$category->id]])->assertSessionHasErrors(['logo_id','menu.0']);
  $this->get($this->url($other,'/'))->assertOk()->assertDontSee('Unique publisher brand');
 }
 public function test_video_sections_and_search_only_show_published_articles():void{
  [$s,$owner]=$this->publisher();
  $category=app(CurrentSite::class)->run($s,function()use($owner){
   $c=Category::firstOrFail();
   foreach(['published','draft'] as $status)Article::create(['category_id'=>$c->id,'user_id'=>$owner->id,'slug'=>'clip-'.$status,'title'=>'Clip '.$status,'body'=>'Video story','youtube_id'=>'abcdefghijk','is_short'=>true,'status'=>$status,'published_at'=>$status==='published'?now()->subMinute():null]);
   return $c;
  });
  $url=$this->url($s,'/newsroom/design');
  $this->actingAs($owner)->post($url.'/draft',$this->data()+['sections'=>[['category_id'=>$category->id,'layout'=>'shorts','title'=>'Our shorts']]])->assertRedirect();
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($this->url($s,'/'))->assertOk()->assertSee('Our shorts')->assertSee('Clip published')->assertDontSee('Clip draft');
  $this->get($this->url($s,'/search?q=Clip'))->assertDontSee('Clip published')->assertDontSee('Clip draft');
  $this->get($this->url($s,'/shorts'))->assertSee('Clip published')->assertSee('data-short-id="abcdefghijk"',false)->assertDontSee('Clip draft');
  $this->get($this->url($s,'/news/clip-published'))->assertRedirect();
 }
 public function test_rejects_invalid_template_and_color():void{
  [$s,$owner]=$this->publisher();$this->actingAs($owner)->post($this->url($s,'/newsroom/design/draft'),array_replace($this->data(),['template'=>'../../bad','accent'=>'red;display:none']))->assertSessionHasErrors(['template','accent']);
 }

 public function test_publisher_logo_upload_is_private_until_published_and_can_be_removed():void{
  \Illuminate\Support\Facades\Storage::fake('local');
  [$s,$owner,$editor]=$this->publisher();
  $s->organisation->update(['slug'=>'london-nepal-news']);
  $url=$this->url($s,'/newsroom/design');
  $home=$this->url($s,'/');
  $this->get($home)->assertOk()->assertDontSee('lnn-round-logo.webp')->assertDontSee('src="/branding/logo"',false);
  $this->actingAs($editor)->post($url.'/draft',$this->data()+['logo_upload'=>\Illuminate\Http\UploadedFile::fake()->image('logo.png',160,80)])->assertForbidden();
  $this->actingAs($owner)->get($url)->assertSee('name="logo_upload"',false);
  $this->post($url.'/draft',$this->data()+['logo_upload'=>\Illuminate\Http\UploadedFile::fake()->image('logo.png',160,80)])->assertRedirect();
  $record=app(CurrentSite::class)->run($s,fn()=>WebsiteDesign::firstOrFail());
  $asset=app(CurrentSite::class)->run($s,fn()=>MediaAsset::findOrFail($record->draft['logo_id']));
  \Illuminate\Support\Facades\Storage::disk('local')->assertExists($asset->path);
  $this->get($home)->assertDontSee('src="/branding/logo"',false);
  $this->get($url.'/preview')->assertSee('src="/newsroom/design/logo"',false);
  $this->get($url.'/logo')->assertOk();
  $this->get($this->url($s,'/branding/logo'))->assertNotFound();
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($home)->assertSee('src="/branding/logo"',false)->assertDontSee('lnn-round-logo.webp');
  $this->get($this->url($s,'/en'))->assertSee('src="/branding/logo"',false);
  $this->get($url)->assertSee('src="/branding/logo"',false);
  $this->get($this->url($s,'/branding/logo'))->assertOk();
  $this->post($url.'/draft',$this->data(2))->assertRedirect();
  $this->post($url.'/publish',['revision'=>3])->assertRedirect();
  $this->get($home)->assertDontSee('src="/branding/logo"',false);
  $this->get($this->url($s,'/branding/logo'))->assertNotFound();
 }

 public function test_round_logo_crop_is_configurable_and_published_only_after_review():void{
  \Illuminate\Support\Facades\Storage::fake('local');
  [$s,$owner]=$this->publisher();
  $url=$this->url($s,'/newsroom/design');
  $home=$this->url($s,'/');
  $this->actingAs($owner)->post($url.'/draft',$this->data()+['logo_shape'=>'round','logo_trim'=>16,'logo_upload'=>\Illuminate\Http\UploadedFile::fake()->image('square.png',200,200)])->assertRedirect()->assertSessionHasNoErrors();
  $this->get($home)->assertDontSee('class="round-logo-frame"',false);
  $this->get($url.'/preview')->assertSee('class="round-logo-frame"',false);
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($home)->assertSee('class="round-logo-frame"',false);
  $row=app(CurrentSite::class)->run($s,fn()=>WebsiteDesign::firstOrFail());
  $this->assertSame(16,$row->published['logo_trim']);
  $this->post($url.'/draft',$this->data(2)+['logo_id'=>$row->published['logo_id'],'logo_shape'=>'round','logo_trim'=>26])->assertSessionHasErrors('logo_trim');
  $this->post($url.'/draft',$this->data(2)+['logo_id'=>$row->published['logo_id'],'logo_shape'=>'original'])->assertRedirect();
  $this->post($url.'/publish',['revision'=>3])->assertRedirect();
  $this->get($home)->assertDontSee('class="round-logo-frame"',false)->assertSee('src="/branding/logo"',false);
 }
 public function test_image_stack_is_selectable_and_only_first_headline_has_a_photo():void{
  [$s,$owner]=$this->publisher();
  app(CurrentSite::class)->run($s,function()use($owner,$s){
   $cat=Category::firstOrFail();
   foreach([1,2,3] as $i)Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Stack story '.$i,'slug'=>'stack-story-'.$i,'body'=>'News content','image_path'=>'sites/'.$s->id.'/articles/stack-'.$i.'.jpg','status'=>'published','published_at'=>now()->subMinutes($i)]);
  });
  $url=$this->url($s,'/newsroom/design');
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('value="image_stack"',false);
  $this->post($url.'/draft',$this->data()+['headline_layout'=>'image_stack'])->assertRedirect()->assertSessionHasNoErrors();
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $html=$this->get($this->url($s,'/'))->assertOk()->getContent();
  $dom=new \DOMDocument();
  $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);
  $xpath=new \DOMXPath($dom);
  $section='//section[contains(concat(" ",normalize-space(@class)," ")," headline-image-stack ")]';
  $this->assertSame(1,$xpath->query($section.'//a[@class="headline-lead-picture"]/img')->length);
  $this->assertStringContainsString('/news/stack-story-1/image',$xpath->query($section.'//a[@class="headline-lead-picture"]/img')->item(0)->getAttribute('src'));
  $this->assertSame('Stack story 1',trim($xpath->query($section.'/h1')->item(0)->textContent));
  $this->assertSame(2,$xpath->query($section.'/h2')->length);
  $this->assertSame('Stack story 2',trim($xpath->query($section.'/h2')->item(0)->textContent));
  $this->assertSame('Stack story 3',trim($xpath->query($section.'/h2')->item(1)->textContent));
 }

 public function test_three_image_banners_preserve_order_editions_and_existing_metadata_controls():void{
  [$site,$owner]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $category=Category::firstOrFail();
   foreach(['ne','en'] as $language)foreach([1,2,3,4] as $i)Article::create([
    'category_id'=>$category->id,'user_id'=>$owner->id,'title'=>"Banner $language $i",'slug'=>"banner-$language-$i",
    'body'=>'News content','source_language'=>$language,'featured'=>$i===1,'image_path'=>"sites/{$site->id}/articles/banner-$language-$i.jpg",
    'status'=>'published','published_at'=>now()->subMinutes($i===1?10:$i)
   ]);
   Article::create(['category_id'=>$category->id,'user_id'=>$owner->id,'title'=>'Unpublished banner','slug'=>'unpublished-banner','body'=>'Draft','status'=>'draft','featured'=>true]);
  });
  $url=$this->url($site,'/newsroom/design');
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('value="featured_stack"',false)->assertSee('value="featured_mosaic"',false);
  $this->post($url.'/draft',$this->data()+['headline_layout'=>'not-a-layout'])->assertSessionHasErrors('headline_layout');
  $this->post($url.'/draft',$this->data()+['headline_layout'=>'featured_stack'])->assertRedirect()->assertSessionHasNoErrors();
  $this->get($this->url($site,'/'))->assertDontSee('data-featured-banner=',false);
  $this->get($url.'/preview')->assertOk()->assertSee('data-featured-banner="featured_stack"',false);
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($this->url($site,'/'))->assertOk()->assertSee('data-featured-banner="featured_stack"',false);

  $this->post($url.'/draft',$this->data(2)+['headline_layout'=>'featured_mosaic'])->assertRedirect()->assertSessionHasNoErrors();
  $this->get($url.'/preview')->assertOk()->assertSee('data-featured-banner="featured_mosaic"',false);
  $this->post($url.'/publish',['revision'=>3])->assertRedirect();

  foreach(array_keys(\App\Themes\Design::TEMPLATES) as $template)foreach(['legacy','blocks'] as $mode)foreach(['featured_stack','featured_mosaic'] as $layout){
   app(CurrentSite::class)->run($site,function()use($template,$mode,$layout){
    $record=WebsiteDesign::firstOrFail();
    $record->update(['published'=>array_replace($record->published,['template'=>$template,'homepage_mode'=>$mode,'homepage_blocks'=>[['id'=>str_repeat('a',24),'type'=>'headlines','title'=>'Headline block']], 'headline_layout'=>$layout,'card_show_category'=>true,'card_show_date'=>true,'card_show_author'=>false])]);
   });
   foreach(['ne'=>'/','en'=>'/en'] as $language=>$path){
    $html=$this->get($this->url($site,$path))->assertOk()->assertSee('data-featured-banner="'.$layout.'"',false)->assertDontSee('Unpublished banner')->getContent();
    $dom=new \DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NONET);$xpath=new \DOMXPath($dom);
    $cards=$xpath->query('//section[@data-featured-banner]//article[contains(@class,"featured-banner-story")]');
    $this->assertSame(3,$cards->length,"$template $mode $layout $language");
    foreach($cards as $i=>$card){
     $image=$xpath->query('./a/img',$card)->item(0);
     $heading=$xpath->query('./'.($i===0?'h1':'h2').'/a',$card)->item(0);
     $this->assertNotNull($image);$this->assertNotNull($heading);
     $this->assertSame("Banner $language ".($i+1),trim($heading->textContent));
     $this->assertStringContainsString("/news/banner-$language-".($i+1)."/image",$image->getAttribute('src'));
     $this->assertSame($heading->getAttribute('href'),$image->parentNode->getAttribute('href'));
     $this->assertSame(1,$xpath->query('./a/following-sibling::*[self::h1 or self::h2]',$card)->length);
     $this->assertSame(2,$xpath->query('.//*[@data-card-meta]',$card)->length);
     $this->assertSame(0,$xpath->query('.//*[@data-card-meta="author"]',$card)->length);
     $this->assertSame($i===0?'eager':'lazy',$image->getAttribute('loading'));
    }
   }
  }
  // Two, one and zero eligible stories: no fabricated cards or duplicate links.
  foreach([2,1,0] as $remaining){
   app(CurrentSite::class)->run($site,function()use($remaining){
    Article::where('source_language','ne')->whereIn('slug',array_map(fn($i)=>"banner-ne-$i",range($remaining+1,4)))->update(['status'=>'archived']);
   });
   $html=$this->get($this->url($site,'/'))->assertOk()->getContent();
   $this->assertSame($remaining,substr_count($html,'class="featured-banner-story"'));
  }
 }

 public function test_breaking_news_ad_slots_are_independently_configurable_and_render_before_headlines():void{
  [$site,$owner]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $cat=Category::firstOrFail();
   Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Breaking banner fixture','slug'=>'breaking-banner-fixture','body'=>'News content','status'=>'published','published_at'=>now()->subMinute()]);
   foreach(['home_after_breaking_1','home_after_breaking_2'] as $slot){
    $asset=MediaAsset::create(['name'=>$slot,'user_id'=>$owner->id,'path'=>'sites/'.$site->id.'/library/'.$slot.'.gif']);
    \App\Models\Advertisement::create(['name'=>$slot,'media_asset_id'=>$asset->id,'placement'=>$slot,'destination'=>'https://example.com','active'=>true,'starts_at'=>now()->subMinute()]);
   }
  });
  $url=$this->url($site,'/newsroom/design');
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('value="home_after_breaking_1"',false)->assertSee('value="home_after_breaking_2"',false);
  $this->post($url.'/draft',array_replace($this->data(),['headline_layout'=>'image_stack','slots'=>\App\Themes\Design::SLOTS]))->assertRedirect()->assertSessionHasNoErrors();
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($this->url($site,'/'))->assertOk()->assertSeeInOrder(['class="breaking-bar"','data-ad-slot="home_after_breaking_1"','data-ad-slot="home_after_breaking_2"','headline-image-stack'],false);
 }


 public function test_dynamic_builder_accepts_more_than_eight_sections_and_preserves_ad_placement_on_reorder():void{
  [$s,$owner,$editor]=$this->publisher();
  $cat=app(CurrentSite::class)->run($s,function()use($owner){
   $cat=Category::firstOrFail();
   Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Builder news fixture','slug'=>'builder-news-fixture','body'=>'Public story','status'=>'published','published_at'=>now()->subMinute()]);
   return $cat;
  });
  $id=str_repeat('a',24);$slot=\App\Themes\HomepageBuilder::customSlot($id);
  $blocks=[['id'=>$id,'type'=>'ad','title_en'=>'Header 1','placement'=>'custom']];
  for($i=1;$i<=10;$i++)$blocks[]=['id'=>sprintf('%024x',$i),'type'=>'category','category_id'=>$cat->id,'layout'=>'grid','title'=>'Builder section '.$i,'title_en'=>'Builder English '.$i];
  $url=$this->url($s,'/newsroom/design');
  $payload=$this->data()+['homepage_mode'=>'blocks','homepage_blocks'=>$blocks];
  $this->actingAs($editor)->post($url.'/draft',$payload)->assertForbidden();
  $this->actingAs($owner)->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();
  $row=app(CurrentSite::class)->run($s,fn()=>WebsiteDesign::firstOrFail());
  $this->assertCount(11,$row->draft['homepage_blocks']);
  $this->assertSame($slot,$row->draft['homepage_blocks'][0]['placement']);
  $this->assertLessThanOrEqual(30,strlen($slot));
  $this->get($this->url($s,'/'))->assertOk()->assertDontSee('Builder section 10');
  $this->get($url.'/preview')->assertOk()->assertSeeInOrder(['Builder section 1','Builder section 10']);
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($this->url($s,'/'))->assertOk()->assertSee('Builder section 10');
  $blocks=array_reverse($blocks);
  $this->post($url.'/draft',array_replace($payload,['revision'=>2,'homepage_blocks'=>$blocks]))->assertRedirect()->assertSessionHasNoErrors();
  $row=app(CurrentSite::class)->run($s,fn()=>WebsiteDesign::firstOrFail());
  $this->assertSame($slot,$row->draft['homepage_blocks'][10]['placement']);
  $this->get($this->url($s,'/'))->assertSeeInOrder(['Builder section 1','Builder section 10']);
  $this->post($url.'/publish',['revision'=>3])->assertRedirect();
  $this->get($this->url($s,'/'))->assertSeeInOrder(['Builder section 10','Builder section 1']);
 }
 public function test_builder_rejects_duplicate_placements_and_foreign_categories():void{
  [$s,$owner]=$this->publisher();
  $other=Website::create(['organisation_id'=>$s->organisation_id,'name'=>'Foreign builder','domain'=>'foreign-builder.example.test','active'=>true]);
  $cat=app(CurrentSite::class)->run($other,fn()=>Category::create(['slug'=>'foreign-builder','name_ne'=>'Foreign','name_en'=>'Foreign']));
  $url=$this->url($s,'/newsroom/design/draft');
  $this->actingAs($owner)->post($url,$this->data()+['homepage_mode'=>'blocks','homepage_blocks'=>[['id'=>str_repeat('b',24),'type'=>'category','category_id'=>$cat->id,'layout'=>'grid']]])->assertSessionHasErrors('homepage_blocks.0.category_id');
  $blocks=[['id'=>str_repeat('c',24),'type'=>'ad','placement'=>'home_top'],['id'=>str_repeat('d',24),'type'=>'ad','placement'=>'home_top']];
  $this->post($url,$this->data()+['homepage_mode'=>'blocks','homepage_blocks'=>$blocks])->assertSessionHasErrors('homepage_blocks');
 }

 public function test_every_theme_honours_dynamic_video_shorts_and_banner_order():void{
  [$s,$owner]=$this->publisher();
  $s->update(['social_links'=>['facebook'=>'https://www.facebook.com/example','youtube'=>'https://www.youtube.com/@example']]);
  app(CurrentSite::class)->run($s,function()use($owner){
   $cat=Category::firstOrFail();
   Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'dynamic-lead-story','title'=>'Dynamic lead story','body'=>'Lead content','status'=>'published','published_at'=>now()->subMinute()]);
   Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'dynamic-short-story','title'=>'Dynamic short story','body'=>'Short content','youtube_id'=>'abcdefghijk','is_short'=>true,'status'=>'published','published_at'=>now()->subMinute()]);
  });
  $url=$this->url($s,'/newsroom/design');$home=$this->url($s,'/');
  $this->actingAs($owner);
  $revision=0;
  foreach(array_keys(\App\Themes\Design::TEMPLATES) as $template){
   $blocks=[['id'=>str_repeat('1',24),'type'=>'shorts','title'=>'Dynamic short heading'],['id'=>str_repeat('2',24),'type'=>'headlines','title'=>'Dynamic header heading'],['id'=>str_repeat('3',24),'type'=>'hero','title'=>'Dynamic video heading']];
   $payload=array_replace($this->data($revision),['template'=>$template,'homepage_mode'=>'blocks','homepage_blocks'=>$blocks,'headline_layout'=>'image_stack','hero_video_mode'=>'manual','hero_youtube_id'=>'abcdefghijk']);
   $this->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->get($url.'/preview')->assertOk()->assertSeeInOrder(['Dynamic short heading','Dynamic header heading','Dynamic video heading'])->assertSee('headline-lead-picture',false);
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   $this->get($home)->assertOk()->assertSee('data-homepage-layout="blocks"',false)->assertSeeInOrder(['Dynamic short heading','Dynamic header heading','Dynamic video heading'])->assertSee('id="homepage-youtube"',false)->assertSee('aria-label="Facebook"',false)->assertSee('class="footer-social-icon"',false)->assertSee('aria-label="YouTube"',false);
   $payload['revision']=$revision;$payload['homepage_blocks']=[$blocks[1]];
   $this->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   $this->get($home)->assertOk()->assertSee('Dynamic header heading')->assertDontSee('id="shorts-feed"',false)->assertDontSee('id="homepage-youtube"',false);
  }
 }

 public function test_article_metadata_has_independent_published_theme_controls():void{
  [$s,$owner]=$this->publisher();
  app(CurrentSite::class)->run($s,function()use($owner){
   Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'metadata-story','title'=>'Metadata story','body'=>'Public story content','status'=>'published','published_at'=>now()->subMinute()]);
  });
  $article=$this->url($s,'/news/metadata-story');$url=$this->url($s,'/newsroom/design');
  $this->get($article)->assertOk()->assertDontSee('article-category-label',false)->assertDontSee('class="article-author"',false)->assertDontSee('class="article-date"',false)->assertSee('article-reading-time',false);
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('name="article_show_category"',false)->assertSee('name="article_show_author"',false)->assertSee('name="article_show_date"',false);
  $this->post($url.'/draft',$this->data()+['article_show_date'=>1])->assertRedirect()->assertSessionHasNoErrors();
  $this->get($article)->assertOk()->assertDontSee('class="article-date"',false);
  $this->post($url.'/publish',['revision'=>1])->assertRedirect();
  $this->get($article)->assertOk()->assertSee('class="article-date"',false)->assertDontSee('class="article-author"',false)->assertDontSee('article-category-label',false);
  $revision=2;
  foreach(array_keys(\App\Themes\Design::TEMPLATES) as $template){
   $this->post($url.'/draft',array_replace($this->data($revision),['template'=>$template,'article_show_date'=>0,'article_show_author'=>1,'article_show_category'=>1]))->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   $this->get($article)->assertOk()->assertSee('class="article-author"',false)->assertSee('article-category-label',false)->assertDontSee('class="article-date"',false)->assertSee('article-reading-time',false);
  }
  $this->post($url.'/draft',$this->data($revision)+['article_show_author'=>'invalid'])->assertSessionHasErrors('article_show_author');
 }

 public function test_card_controls_apply_to_home_and_category_without_changing_article_controls():void{
  [$s,$owner]=$this->publisher();
  $cat=app(CurrentSite::class)->run($s,function()use($owner){
   $cat=Category::firstOrFail();
   for($i=0;$i<5;$i++)Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'card-controls-'.$i,'title'=>'Card controls '.$i,'body'=>'Public story','status'=>'published','published_at'=>now()->subMinutes($i+1)]);
   return $cat;
  });
  $home=$this->url($s,'/');$category=$this->url($s,'/category/'.$cat->slug);$url=$this->url($s,'/newsroom/design');
  foreach([$home,$category] as $page)$this->get($page)->assertOk()->assertSee('Card controls')->assertDontSee('data-card-meta=',false);
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('name="card_show_author"',false)->assertSee('name="card_show_date"',false)->assertSee('name="card_show_category"',false);
  $revision=0;
  foreach(array_keys(\App\Themes\Design::TEMPLATES) as $template){
   $payload=array_replace($this->data($revision),['template'=>$template,'card_show_author'=>1,'card_show_date'=>0,'card_show_category'=>1,'article_show_author'=>0,'article_show_date'=>0,'article_show_category'=>0]);
   $this->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->get($category)->assertOk()->assertDontSee('data-card-meta=',false);
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   foreach([$home,$category] as $page)$this->get($page)->assertOk()->assertSee('data-card-meta="author"',false)->assertSee('data-card-meta="category"',false)->assertDontSee('data-card-meta="date"',false);
   $this->get($this->url($s,'/news/card-controls-0'))->assertOk()->assertDontSee('class="article-author"',false)->assertDontSee('article-category-label',false)->assertDontSee('class="article-date"',false);
   $payload=array_replace($payload,['revision'=>$revision,'card_show_author'=>0,'card_show_date'=>1,'card_show_category'=>0]);
   $this->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   foreach([$home,$category] as $page)$this->get($page)->assertOk()->assertSee('data-card-meta="date"',false)->assertDontSee('data-card-meta="author"',false)->assertDontSee('data-card-meta="category"',false);
   $payload=array_replace($payload,['revision'=>$revision,'card_show_date'=>0]);
   $this->post($url.'/draft',$payload)->assertRedirect()->assertSessionHasNoErrors();$revision++;
   $this->post($url.'/publish',['revision'=>$revision])->assertRedirect();$revision++;
   foreach([$home,$category] as $page)$this->get($page)->assertOk()->assertDontSee('data-card-meta=',false);
  }
 }
}
