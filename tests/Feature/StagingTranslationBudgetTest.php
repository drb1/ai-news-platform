<?php
namespace Tests\Feature;
use App\Editorial\{StagingTranslationBudget,AiGeneration};
use App\Models\{Article,Category,User,Website,AiUsage};
use App\Jobs\GenerateNewsAi;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Bus,Http};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class StagingTranslationBudgetTest extends TestCase{
 use RefreshDatabase;
 public function test_lifetime_cap_counts_distinct_articles_across_retries_and_is_not_applied_to_production():void{
  config(['lnn.deployment_role'=>'staging']);
  foreach(range(1,80) as $id)$this->assertTrue(StagingTranslationBudget::reserve($id));
  $this->assertTrue(StagingTranslationBudget::reserve(1));
  $this->assertFalse(StagingTranslationBudget::reserve(81));
  $this->assertCount(80,StagingTranslationBudget::allocatedWhenFull());
  config(['lnn.deployment_role'=>'production']);
  $this->assertTrue(StagingTranslationBudget::reserve(81));
  $this->assertNull(StagingTranslationBudget::allocatedWhenFull());
  config(['lnn.deployment_role'=>'staging']);
  $this->assertFalse(StagingTranslationBudget::reserve(81));
 }
 public function test_manual_enqueue_and_preexisting_queue_job_cannot_bypass_cap():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Budget tester','email'=>'budget-tester@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  config(['lnn.deployment_role'=>'staging','lnn.openai_key'=>'fake']);
  Http::fake();Bus::fake();
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $article=Article::create(['user_id'=>$owner->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'budget-test','title'=>'Budget test','body'=>'Article body','status'=>'draft']);
   foreach(range(100000,100079) as $id)$this->assertTrue(StagingTranslationBudget::reserve($id));
   try{app(AiGeneration::class)->enqueue($article,'translation');$this->fail('Expected cap rejection');}
   catch(ValidationException $e){$this->assertStringContainsString('80 distinct articles',$e->errors()['ai'][0]);}
   $this->assertFalse(AiUsage::where('article_id',$article->id)->exists());
   $usage=AiUsage::create(['article_id'=>$article->id,'kind'=>'translation','source_hash'=>$article->sourceHash(),'status'=>'queued','input_chars'=>10,'billing_mode'=>app(\App\Billing\Entitlements::class)->requireAi('translation')->ai_mode]);
   (new GenerateNewsAi($site->id,$usage->id))->handle();
   $this->assertSame('staging_translation_limit',$usage->fresh()->error_code);
  });
  Http::assertNothingSent();
 }
}
