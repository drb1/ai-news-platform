<?php
namespace Tests\Feature;
use App\Models\{Article,Category,User,Website,AiUsage};
use App\Services\HistoricalTranslationBatch;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
final class HistoricalTranslationBatchTest extends TestCase{
 use RefreshDatabase;
 public function test_preview_submit_collect_and_stale_source_never_approve():void{
  $this->seed();config(['lnn.ai_batch_enabled'=>true,'lnn.deployment_role'=>'production','lnn.openai_key'=>'fake-key','lnn.openai_model'=>'gpt-5-mini','lnn.ai_daily_attempt_limit'=>10,'lnn.ai_daily_token_limit'=>250000]);
  $site=Website::firstOrFail();$site->forceFill(['active'=>true,'translation_daily_limit'=>10,'editorial_ai_limits'=>['historical_enabled'=>true,'historical_batch_size'=>10],'ai_automation'=>['translation_en'=>true,'translation_ne'=>true,'summary'=>false]])->save();
  $owner=User::create(['name'=>'Batch owner','email'=>'batch-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  [$a,$b,$held]=app(CurrentSite::class)->run($site,function()use($owner){
   $articles=[];
   foreach([false,false,true] as $i=>$hold){
    $a=Article::create(['legacy_id'=>80010+$i,'slug'=>'batch-'.$i,'title'=>'Original '.$i,'body'=>'<p>Original article.</p>','body_format'=>'html','source_language'=>'ne','category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'status'=>'published','revision'=>1,'published_at'=>'2020-01-01 12:00:00']);
    $a->forceFill(['legacy_data'=>['source'=>'wordpress','source_fingerprint'=>str_repeat('a',64),'migration_issues'=>$hold?['Missing media']:[]],'import_translation'=>false])->save();$articles[]=$a;
   }return $articles;
  });
  $group=null;$usageIds=[];$resultFile='';
  Http::preventStrayRequests();
  Http::fake(function($request)use(&$group,&$resultFile,$site){
   $url=$request->url();
   if($url==='https://api.openai.com/v1/files'&&$request->method()==='POST')return Http::response(['id'=>'file-input123']);
   if($url==='https://api.openai.com/v1/batches'&&$request->method()==='POST'){
    $group=$request['metadata']['archive_group'];$this->assertSame('/v1/responses',$request['endpoint']);$this->assertSame('24h',$request['completion_window']);
    return Http::response(['id'=>'batch_test123','status'=>'validating']);
   }
   if($url==='https://api.openai.com/v1/batches/batch_test123')return Http::response(['id'=>'batch_test123','status'=>'completed','input_file_id'=>'file-input123','endpoint'=>'/v1/responses','metadata'=>['archive_group'=>$group,'website_id'=>(string)$site->id],'output_file_id'=>'file-output123']);
   if($url==='https://api.openai.com/v1/files/file-output123/content')return Http::response($resultFile,200,['Content-Type'=>'application/jsonl']);
   throw new \RuntimeException('Unexpected test endpoint.');
  });
  $svc=app(HistoricalTranslationBatch::class);
  $preview=$svc->submit($site,$owner,10,0,false);$this->assertSame(2,$preview['selected']);Http::assertNothingSent();
  $this->assertDatabaseCount('ai_usages',0);
  $submitted=$svc->submit($site,$owner,10,0,true);$this->assertSame($group,$submitted['group']);$this->assertSame('batch_test123',$submitted['provider_batch_id']);$this->assertSame(2,$submitted['selected']);
  $usageIds=app(CurrentSite::class)->run($site,function()use($a,$b){
   $ids=AiUsage::whereIn('article_id',[$a->id,$b->id])->orderBy('id')->pluck('id')->all();
   $b->update(['title'=>'Changed after submission','revision'=>2]);return $ids;
  });
  $payload=['title'=>'English translation','segments'=>['segment_1'=>'Translated body.'],'summary_points'=>['One concise sentence.'],'source_summary_points'=>['मूल समाचारको सारांश।']];
  $body=['status'=>'completed','usage'=>['input_tokens'=>100,'output_tokens'=>80],'output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($payload)]]]]];
  foreach(array_reverse($usageIds) as $id)$resultFile.=json_encode(['custom_id'=>'usage-'.$id,'response'=>['status_code'=>200,'body'=>$body],'error'=>null])."\n";
  $done=$svc->collect($site,$owner,$group);
  $this->assertSame(1,$done['generated']);$this->assertSame(1,$done['skipped']);$this->assertSame(0,$done['failed']);
  $this->assertDatabaseHas('ai_outputs',['article_id'=>$a->id,'kind'=>'translation','approved_at'=>null]);
  $this->assertDatabaseMissing('ai_outputs',['article_id'=>$b->id]);$this->assertDatabaseMissing('ai_usages',['article_id'=>$held->id]);
  $this->assertDatabaseHas('articles',['id'=>$a->id,'status'=>'published']);$this->assertDatabaseHas('ai_usages',['article_id'=>$a->id,'status'=>'generated','input_tokens'=>100,'batch_reserved_tokens'=>null]);
  $this->assertSame('already_reconciled',$svc->collect($site,$owner,$group)['status']);
 }
}
