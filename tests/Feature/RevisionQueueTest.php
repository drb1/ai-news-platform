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
}