<?php
namespace Tests\Feature;
use App\Editorial\ArticleText;
use App\Models\{Article,Category,Website,User};
use App\Tenancy\CurrentSite;
use App\Services\NewsAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class VisualNewsroomTest extends TestCase {
 use RefreshDatabase;
 private function setupPublisher():array{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'visual-owner@example.test','password'=>'test-password-123456']);
  $writer=User::create(['name'=>'Writer','email'=>'visual-writer@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($writer->id,['role'=>'contributor']);
  return [$site,$owner,$writer];
 }
 public function test_html_is_sanitized_and_plain_ai_input_preserves_words():void{
  $html=ArticleText::sanitize('<h2>नेपाल</h2><p onclick="alert(1)">Hello <b>world</b><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">link</a></p>');
  $this->assertStringContainsString('<h2>नेपाल</h2>',$html);
  $this->assertStringContainsString('<strong>world</strong>',$html);
  foreach(['onclick','<script','<img','javascript:','alert(1)'] as $bad)$this->assertStringNotContainsString($bad,$html);
  $this->assertStringContainsString("नेपाल\nHello worldlink",ArticleText::plain($html,'html'));
 }
 public function test_inline_category_and_byline_keep_creator_identity():void{
  [$site,$owner,$writer]=$this->setupPublisher();$url='http://'.$site->domain.'/newsroom/articles';
  $data=['title'=>'Test article','body'=>'<p>Formatted text</p>','body_format'=>'html','status'=>'draft','new_category_name'=>'नयाँ विषय','new_category_english'=>'New subject','author_name'=>'Guest author'];
  $this->actingAs($owner)->post($url,$data)->assertRedirect();
  app(CurrentSite::class)->run($site,function()use($owner){
   $a=Article::firstOrFail();$this->assertSame($owner->id,$a->user_id);$this->assertSame('Guest author',$a->byline());$this->assertSame('New subject',$a->category->name_en);
  });
  $this->actingAs($writer)->post($url,array_replace($data,['new_category_name'=>'Restricted','new_category_english'=>'Restricted']))->assertForbidden();
 }
 public function test_demo_ai_can_be_tested_locally_with_mocked_provider():void{
  [$site,$owner]=$this->setupPublisher();
  $article=app(CurrentSite::class)->run($site,function()use($owner){
   $a=Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'demo-ai-test','title'=>'नमुना','body'=>'नमुना लेख','status'=>'draft']);
   $a->forceFill(['is_demo'=>true])->save();return $a;
  });
  $this->app->instance('env','local');config(['lnn.demo_ai_enabled'=>true,'lnn.openai_key'=>'fake']);
  $this->mock(NewsAi::class,fn($mock)=>$mock->shouldReceive('generate')->once()->andReturn(['title'=>'Sample','body'=>'Sample article']));
  $token=\Illuminate\Support\Str::random(40);
  $this->actingAs($owner)->withSession(['_token'=>$token])->post('http://'.$site->domain.'/newsroom/articles/'.$article->id.'/ai/translation',['_token'=>$token])->assertRedirect();
  $usage=\App\Models\AiUsage::withoutGlobalScopes()->where('website_id',$site->id)->where('article_id',$article->id)->where('kind','translation')->firstOrFail();(new \App\Jobs\GenerateNewsAi($site->id,$usage->id))->handle();$this->assertDatabaseHas('ai_outputs',['article_id'=>$article->id,'kind'=>'translation']);
 }

 public function test_editor_loads_only_referenced_media_and_search_is_paginated_and_scoped():void{
  [$site,$owner,$writer]=$this->setupPublisher();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other library','domain'=>'other-editor-media.example.test','active'=>true]);
  [$article,$asset]=app(CurrentSite::class)->run($site,function()use($owner){
   $asset=\App\Models\MediaAsset::create(['name'=>'Attached photo','path'=>'sites/'.app(CurrentSite::class)->id().'/library/attached.png','user_id'=>$owner->id]);
   for($i=0;$i<25;$i++)\App\Models\MediaAsset::create(['name'=>'Searchable library image '.$i,'path'=>'sites/'.app(CurrentSite::class)->id().'/library/'.$i.'.png','user_id'=>$owner->id]);
   $article=Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'editor-media-test','title'=>'Test article','body'=>'Body','status'=>'draft','inline_media'=>[['asset_id'=>$asset->id,'after'=>1]]]);
   return [$article,$asset];
  });
  $foreign=app(CurrentSite::class)->run($other,fn()=>\App\Models\MediaAsset::create(['name'=>'Searchable foreign image','path'=>'sites/'.$other->id.'/library/foreign.png','user_id'=>$owner->id]));
  $root='http://'.$site->domain;
  $this->actingAs($owner)->get($root.'/newsroom/articles/'.$article->id.'/edit')->assertOk()->assertViewHas('assets',fn($assets)=>$assets->count()===1&&$assets->first()->id===$asset->id)->assertSee('Attached photo')->assertDontSee('Searchable library image');
  $url=$root.'/newsroom/media/editor-picker';
  $this->getJson($url.'?q=Searchable')->assertOk()->assertJsonCount(20,'items')->assertJsonPath('more',true)->assertDontSee('Searchable foreign image');
  $this->getJson($url.'?q=Searchable&page=2')->assertOk()->assertJsonCount(5,'items')->assertJsonPath('more',false);
  $this->getJson($url.'?'.http_build_query(['ids'=>[$asset->id,$foreign->id]]))->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.id',$asset->id);
  $this->actingAs($writer)->getJson($url.'?q=Searchable')->assertForbidden();
 }
}
