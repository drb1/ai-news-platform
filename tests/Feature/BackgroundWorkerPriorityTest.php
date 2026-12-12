<?php
namespace Tests\Feature;

use App\Editorial\{AiGeneration,AutomaticTranslation};
use App\Jobs\GenerateNewsAi;
use App\Models\{AiUsage,Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus,Cache,Http};
use Tests\TestCase;

final class BackgroundWorkerPriorityTest extends TestCase
{
    use RefreshDatabase;

    public function test_automatic_translation_is_bounded_and_editor_jobs_keep_priority(): void
    {
        config(['app.url'=>'http://publisher.example.test','lnn.platform_host'=>'localhost','lnn.public_host'=>'','lnn.openai_key'=>'test-key','lnn.deployment_role'=>'production','lnn.translate_imports'=>true,'lnn.ai_daily_attempt_limit'=>50,'lnn.ai_daily_token_limit'=>250000,'cache.default'=>'array','remote.mode'=>false]);
        $this->seed();
        $site=Website::firstOrFail();
        $site->update(['active'=>true,'auto_translation'=>true,'translation_daily_limit'=>50]);
        $user=User::create(['name'=>'Worker test','email'=>'worker-test@example.test','password'=>'test-password-123456']);
        Bus::fake();
        Http::preventStrayRequests();
        app(CurrentSite::class)->run($site,function()use($site,$user){
            $category=Category::firstOrFail();
            $articles=[];
            for($i=1;$i<=3;$i++){
                $articles[]=Article::create(['category_id'=>$category->id,'user_id'=>$user->id,'slug'=>'worker-test-'.$i,'title'=>'Article '.$i,'body'=>'Article body '.$i,'status'=>'published','published_at'=>now()->subMinute()]);
            }
            $ai=app(AiGeneration::class);
            $ai->enqueue($articles[0],'translation',false,true);
            $ai->enqueue($articles[1],'translation',false,true);
            $this->assertSame(1,AiUsage::where('kind','translation')->count());
            $this->assertSame(0,app(AutomaticTranslation::class)->run());
            Bus::assertDispatched(GenerateNewsAi::class,fn($job)=>$job->queue==='news-ai-auto');
            $ai->enqueue($articles[2],'summary');
            Bus::assertDispatched(GenerateNewsAi::class,fn($job)=>$job->queue==='news-ai');
            $usage=AiUsage::where('kind','translation')->firstOrFail();
            $lock=Cache::lock('lnn-ai:'.$site->id.':'.$usage->article_id.':translation',200);
            $this->assertTrue($lock->get());
            try{
                (new GenerateNewsAi($site->id,$usage->id))->handle();
                $this->assertSame('queued',$usage->fresh()->status);
            }finally{$lock->release();}
        });
    }
}
