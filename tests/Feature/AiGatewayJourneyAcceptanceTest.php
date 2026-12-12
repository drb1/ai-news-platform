<?php
namespace Tests\Feature;

use App\Billing\GatewayWallet;
use App\Editorial\AiGeneration;
use App\Jobs\GenerateNewsAi;
use App\Models\{AiUsage,Article,Category,GlobalAiSetting,Licence,Organisation,Plan,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class AiGatewayJourneyAcceptanceTest extends TestCase{
 use RefreshDatabase;

 private function publisher(string $slug,Plan $plan,int $budget):array{
  $org=Organisation::create(['name'=>$slug.' news','slug'=>$slug]);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>$org->name,'domain'=>$slug.'.example.test','active'=>true]);
  $owner=User::create(['name'=>$slug.' owner','email'=>$slug.'@example.test','password'=>'fixture-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'lifetime','status'=>'active','starts_at'=>now(),'ai_mode'=>'gateway']);
  DB::table('publisher_ai_policies')->insert(['organisation_id'=>$org->id,'daily_units'=>20,'monthly_units'=>100,'monthly_budget_minor'=>$budget,'prepaid_required'=>true,'created_at'=>now(),'updated_at'=>now()]);
  app(GatewayWallet::class)->grant($org->id,50,'ai-journey-'.$slug,'Synthetic test credit');
  $articles=app(CurrentSite::class)->run($site,function()use($owner,$slug){
   $cat=Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']);
   $rows=[];
   for($i=1;$i<=3;$i++)$rows[]=Article::create(['user_id'=>$owner->id,'category_id'=>$cat->id,'title'=>$slug.' headline '.$i,'body'=>'Synthetic article '.$i,'source_language'=>'ne','slug'=>'story-'.$i,'status'=>'published','published_at'=>now()->subMinute()]);
   return $rows;
  });
  return [$site,$owner,$articles];
 }
 private function queue(Website $site,Article $article,string $kind='summary'):AiUsage{
  return app(CurrentSite::class)->run($site,function()use($article,$kind){
   app(AiGeneration::class)->enqueue($article,$kind);
   return AiUsage::where('article_id',$article->id)->where('kind',$kind)->latest('id')->firstOrFail();
  });
 }
 private function runJob(Website $site,AiUsage $usage):void{(new GenerateNewsAi($site->id,$usage->id))->handle();}
 private function response(array $points):array{
  return ['status'=>'completed','model'=>'fixture-model','usage'=>['input_tokens'=>20,'output_tokens'=>15],'output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['points'=>$points])]]]]];
 }
 public function test_two_publishers_gateway_failure_duplicate_delivery_budget_and_approval():void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.deployment_role'=>'staging','lnn.ai_daily_attempt_limit'=>50,'lnn.ai_daily_token_limit'=>250000,'remote.mode'=>false,'reader.captcha_enabled'=>false]);
  Http::preventStrayRequests();
  $plan=Plan::create(['name'=>'AI acceptance','code'=>'ai-acceptance','features'=>['cms','ai.summary'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
  GlobalAiSetting::create(['settings'=>['enabled'=>true,'openai_key'=>'synthetic-key','openai_model'=>'fixture-model','operation_prices_minor'=>['summary'=>7]]]);
  [$a,$ownerA,$articlesA]=$this->publisher('alpha-ai', $plan,14);
  [$b,$ownerB,$articlesB]=$this->publisher('beta-ai', $plan,7);
  $wallet=app(GatewayWallet::class);
  Http::fake(['https://api.openai.com/v1/responses'=>Http::sequence()
   ->push($this->response(['Alpha exclusive summary one','Alpha exclusive summary two']))
   ->push(['error'=>['message'=>'Synthetic provider failure']],503)
   ->push($this->response(['Beta exclusive summary one','Beta exclusive summary two']))]);
  // Duplicate submission is deduplicated before the provider is contacted.
  $j1=$this->queue($a,$articlesA[0]);
  $this->assertSame($j1->id,$this->queue($a,$articlesA[0])->id);
  Http::assertNothingSent();
  $this->runJob($a,$j1);$this->runJob($a,$j1);
  Http::assertSentCount(1);
  $this->assertDatabaseHas('ai_usages',['id'=>$j1->id,'status'=>'generated','input_tokens'=>20,'output_tokens'=>15]);
  $this->assertSame(43,$wallet->balance($a->organisation_id));
  $this->assertSame(50,$wallet->balance($b->organisation_id));
  $output=app(CurrentSite::class)->run($a,fn()=>$articlesA[0]->outputs()->sole());
  $this->assertNull($output->approved_at);
  $aUrl='https://'.$a->domain;$bUrl='https://'.$b->domain;
  $this->get($aUrl.'/news/story-1')->assertOk()->assertDontSee('Alpha exclusive summary one');
  // A real provider error keeps the reserved gateway charge; no automatic retry.
  $j2=$this->queue($a,$articlesA[1]);$this->runJob($a,$j2);$this->runJob($a,$j2);
  $this->assertDatabaseHas('ai_usages',['id'=>$j2->id,'status'=>'failed','error_code'=>'generation_failed']);
  $this->assertSame(36,$wallet->balance($a->organisation_id));Http::assertSentCount(2);
  $this->assertDatabaseHas('global_ai_requests',['organisation_id'=>$a->organisation_id,'status'=>'failed','reserved_minor'=>7]);
  // The third request cannot exceed the monthly monetary cap.
  try{$this->queue($a,$articlesA[2]);$this->fail('Budget-exhausted request was queued');}catch(\Illuminate\Validation\ValidationException $e){$this->assertStringContainsString('Monthly gateway spending limit reached',implode(' ', $e->errors()['ai']));}
  $this->assertDatabaseMissing('ai_usages',['article_id'=>$articlesA[2]->id,'kind'=>'summary']);
  $this->assertSame(36,$wallet->balance($a->organisation_id));Http::assertSentCount(2);
  // Another publisher retains independent budget and output visibility.
  $j4=$this->queue($b,$articlesB[0]);$this->runJob($b,$j4);
  $this->assertDatabaseHas('ai_usages',['id'=>$j4->id,'status'=>'generated']);
  $this->assertSame(43,$wallet->balance($b->organisation_id));
  $this->assertDatabaseCount('global_ai_requests',3);
  $this->assertDatabaseCount('ai_outputs',2);
  Http::assertSentCount(3);
  Http::assertSent(fn($r)=>$r->hasHeader('Authorization','Bearer synthetic-key')&&$r['store']===false&&$r['text']['format']['strict']===true);
  $this->actingAs($ownerB,'web')->post($bUrl.'/newsroom/articles/'.$articlesB[0]->id.'/outputs/'.$output->id.'/approve')->assertNotFound();
  $this->actingAs($ownerA,'web')->post($aUrl.'/newsroom/articles/'.$articlesA[0]->id.'/outputs/'.$output->id.'/approve')->assertRedirect();
  $this->get($aUrl.'/news/story-1')->assertOk()->assertSee('Alpha exclusive summary one')->assertDontSee('Beta exclusive summary one');
  $this->get($bUrl.'/news/story-1')->assertOk()->assertDontSee('Alpha exclusive summary one')->assertDontSee('Beta exclusive summary one');
  // Editing the source hides approval from the outdated revision.
  app(CurrentSite::class)->run($a,fn()=>$articlesA[0]->update(['body'=>'Revised synthetic article']));
  $this->get($aUrl.'/news/story-1')->assertOk()->assertDontSee('Alpha exclusive summary one');
  Http::assertSentCount(3);
 }
}
