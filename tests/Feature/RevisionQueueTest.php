<?php
namespace Tests\Feature;
use App\Models\{Article,ArticleRevision,Category,Website,User,AiUsage};
use App\Tenancy\CurrentSite;
use App\Jobs\GenerateNewsAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class RevisionQueueTest extends TestCase{
 use RefreshDatabase;
 public function test_revision_restore_creates_new_draft():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'revision-owner@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $cat=app(CurrentSite::class)->run($site,fn()=>Category::firstOrFail());$root='http://'.$site->domain;
  $this->actingAs($owner)->post($root.'/newsroom/articles',['title'=>'First title','body'=>'Original body','status'=>'draft','category_id'=>$cat->id])->assertRedirect();
  $a=app(CurrentSite::class)->run($site,fn()=>Article::where('title','First title')->firstOrFail());
  $this->put($root.'/newsroom/articles/'.$a->id,['title'=>'Updated title','body'=>'Updated body','status'=>'published','category_id'=>$cat->id,'revision'=>1])->assertRedirect();
  $version=app(CurrentSite::class)->run($site,fn()=>ArticleRevision::where('article_id',$a->id)->where('revision',1)->firstOrFail());
  $this->post($root.'/newsroom/articles/'.$a->id.'/revisions/'.$version->id.'/restore',['revision'=>2])->assertRedirect();
  $this->assertDatabaseHas('articles',['id'=>$a->id,'title'=>'First title','body'=>'Original body','status'=>'draft','revision'=>3]);$this->assertDatabaseHas('article_revisions',['article_id'=>$a->id,'revision'=>3]);
 }
 public function test_queued_translation_is_deduplicated_and_stale_job_does_not_call_provider():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'queue-owner@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $a=app(CurrentSite::class)->run($site,fn()=>Article::create(['user_id'=>$owner->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'queue-test','title'=>'Original','body'=>'Original text','status'=>'draft','revision'=>1]));
  config(['lnn.openai_key'=>'fake']);Http::fake();$root='http://'.$site->domain;
  $this->actingAs($owner)->post($root.'/newsroom/articles/'.$a->id.'/ai/translation')->assertRedirect();
  $this->post($root.'/newsroom/articles/'.$a->id.'/ai/translation')->assertRedirect();
  $this->assertDatabaseCount('jobs',1);Http::assertNothingSent();
  $id=app(CurrentSite::class)->run($site,function()use($a){$a->update(['body'=>'New text']);return AiUsage::where('article_id',$a->id)->firstOrFail()->id;});
  (new GenerateNewsAi($site->id,$id))->handle();Http::assertNothingSent();$this->assertDatabaseHas('ai_usages',['id'=>$id,'status'=>'failed']);
 }

 public function test_translation_result_and_expired_job_status_are_returned_without_page_reload():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Owner','email'=>'translation-status@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $article=app(CurrentSite::class)->run($site,fn()=>Article::create(['user_id'=>$owner->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'translation-status','title'=>'मूल शीर्षक','body'=>'मूल समाचार','status'=>'draft','revision'=>1]));
  config(['lnn.openai_key'=>'fake','lnn.openai_model'=>'gpt-5-mini']);
  $payload=['title'=>'English headline','segments'=>['English translated article.'],'summary_points'=>['First point','Second point']];
  Http::fake(['https://api.openai.com/v1/responses'=>Http::response(['status'=>'completed','model'=>'gpt-5-mini','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($payload)]]]],'usage'=>['input_tokens'=>12,'output_tokens'=>24]])]);
  $root='http://'.$site->domain;$this->actingAs($owner);
  $this->get($root.'/newsroom/articles/'.$article->id.'/edit')->assertOk()->assertSee('id="newsroom-sidebar"',false)->assertSee('class="newsroom-menu"',false)->assertDontSee('class="admin-links"',false);
  $this->post($root.'/newsroom/articles/'.$article->id.'/ai/translation')->assertRedirect();
  $usage=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('article_id',$article->id)->where('kind','translation')->firstOrFail());
  $url=$root.'/newsroom/articles/'.$article->id.'/ai-jobs?'.http_build_query(['source'=>$article->sourceHash(),'ids'=>[$usage->id]]);
  $this->getJson($url)->assertOk()->assertJsonPath('jobs.0.status','queued');
  (new GenerateNewsAi($site->id,$usage->id))->handle();
  Http::assertSent(fn($request)=>$request['reasoning']['effort']==='minimal');
  $response=$this->getJson($url)->assertOk()->assertJsonPath('jobs.0.status','generated');
  $this->assertStringContainsString('English translated article.', $response->json('jobs.0.html'));
  $this->assertStringContainsString('Approve for publication', $response->json('jobs.0.html'));
  $stale=app(CurrentSite::class)->run($site,function()use($article){
   $j=AiUsage::create(['article_id'=>$article->id,'kind'=>'summary','source_hash'=>$article->sourceHash(),'status'=>'started','input_chars'=>12,'billing_mode'=>'platform']);
   AiUsage::whereKey($j->id)->update(['updated_at'=>now()->subMinutes(6)]);return $j;
  });
  $response=$this->getJson($root.'/newsroom/articles/'.$article->id.'/ai-jobs?'.http_build_query(['source'=>$article->sourceHash(),'ids'=>[$stale->id]]))->assertOk();
  $job=collect($response->json('jobs'))->firstWhere('id',$stale->id);
  $this->assertNotNull($job);$this->assertSame('failed',$job['status']);
  $this->assertStringContainsString('Retry generation',$job['html']);
  $this->artisan('news:recover-ai-jobs')->assertExitCode(0);
  $this->assertDatabaseHas('ai_usages',['id'=>$stale->id,'status'=>'failed','error_code'=>'stale_job']);
 }
}
