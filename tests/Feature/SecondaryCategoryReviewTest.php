<?php
namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Editorial\CategoryClassificationCodec;
use App\Models\{Article,Category,Licence,Organisation,User,Website};
use App\Services\{CategoryArchiveRunner,HistoricalCategoryClassification};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

final class SecondaryCategoryReviewTest extends TestCase {
 use RefreshDatabase;

 private function site(string $slug):Website {
  $org=Organisation::create(['slug'=>$slug,'name'=>$slug]);
  return Website::create(['organisation_id'=>$org->id,'domain'=>$slug.'.example.test','name'=>$slug,'active'=>true]);
 }
 private function record(Website $site,array $snapshot,array $results,string $status='applied'):string {
  $id=(string)Str::uuid();
  DB::table('category_classification_groups')->insert(['id'=>$id,'website_id'=>$site->id,'status'=>$status,'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'results'=>json_encode($results,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
  return $id;
 }
 private function classificationFixture(Article $a,bool $review):array {
  return ['article_id'=>$a->id,'primary'=>'politics','additional'=>[],'requires_review'=>$review,'reason'=>$review?'Conflicting dates.':'Political subject clear; editorial warning: conflicting dates.'];
 }
 public function test_secondary_selection_and_apply_preserve_original_history_and_publication_state():void {
  Http::preventStrayRequests();
  config(['remote.mode'=>false,'lnn.openai_model'=>'test-model']);
  $site=$this->site('secondary');
  $other=$this->site('other');
  $user=User::create(['name'=>'Editor','email'=>'secondary@example.test','password'=>'secret']);
  $foreign=app(CurrentSite::class)->run($other,function()use($user){
   $c=Category::create(['slug'=>'old','name_ne'=>'Old','name_en'=>'Old']);
   return Article::create(['category_id'=>$c->id,'user_id'=>$user->id,'slug'=>'foreign','title'=>'Foreign headline','body'=>'Foreign article','legacy_id'=>100,'status'=>'draft']);
  });
  app(CurrentSite::class)->run($site,function()use($site,$user,$foreign){
   $old=Category::create(['slug'=>'old','name_ne'=>'Old','name_en'=>'Old']);
   $target=Category::create(['slug'=>'politics','name_ne'=>'Politics','name_en'=>'Politics']);
   $make=function(string $slug,string $status,?int $legacy)use($user,$old){
    return Article::create(['category_id'=>$old->id,'user_id'=>$user->id,'slug'=>$slug,'title'=>'Political headline '.$slug,'body'=>'Political article with inconsistent dates.','status'=>$status,'legacy_id'=>$legacy,'published_at'=>$status==='published'?now()->subDay():null]);
   };
   $flagged=$make('flagged','published',1);
   $accepted=$make('accepted','published',2);
   $unflagged=$make('unflagged','published',3);
   $draft=$make('draft','draft',4);
   $archived=$make('archived','archived',5);
   $new=$make('new','published',null);
   $demo=$make('demo','draft',6);$demo->forceFill(['is_demo'=>true])->save();
   $service=app(HistoricalCategoryClassification::class);
   $first=$service->prepare(['politics'],2,0,[$old->id],$accepted->id,true);
   $prior=$this->record($site,['categories'=>$first['categories'],'states'=>$first['states']],[$flagged->id=>$this->classificationFixture($flagged,true),$accepted->id=>$this->classificationFixture($accepted,false)]);
   $ids=$service->secondaryCandidates([$old->id],$demo->id);
   $this->assertSame([$flagged->id,$draft->id,$archived->id],$ids);
   $this->assertNotContains($foreign->id,$ids);
   $parent=(string)Str::uuid();
   DB::table('category_archive_runs')->insert(['id'=>$parent,'website_id'=>$site->id,'status'=>'complete','policy'=>json_encode(['allow'=>['politics'],'source'=>[$old->id],'last_id'=>$demo->id],JSON_THROW_ON_ERROR),'cursor'=>$demo->id,'created_at'=>now(),'updated_at'=>now()]);
   $lic=new Licence(['ai_mode'=>'gateway']);
   $this->mock(Entitlements::class,function($mock)use($lic){$mock->shouldReceive('requireAi')->with('categorise')->andReturn($lic);});
   $runner=app(CategoryArchiveRunner::class);
   $created=$runner->create([],[],10,5000000,1000000,5000000,0,false,$parent);
   $this->assertSame(3,$created['policy']['secondary_candidates']);
   $this->assertSame($parent,$created['policy']['secondary_of']);
   $policy=json_decode(DB::table('category_archive_runs')->where('id',$created['run'])->value('policy'),true);
   $this->assertSame($ids,$policy['secondary_ids']);
   $prepared=$service->prepare(['politics'],10,0,[$old->id],$demo->id,false,$ids);
   $this->assertSame($ids,array_column($prepared['states'],'id'));
   $this->assertStringContainsString('SECONDARY REVIEW',$prepared['request']['instructions']);
   $group=$this->record($site,['categories'=>$prepared['categories'],'states'=>$prepared['states'],'secondary'=>true],[$flagged->id=>$this->classificationFixture($flagged,false),$draft->id=>$this->classificationFixture($draft,false),$archived->id=>$this->classificationFixture($archived,false)],'review');
   $this->assertSame(3,$service->apply($group)['changed']);
   foreach([$flagged,$draft,$archived] as $a){
    $fresh=$a->fresh();
    $this->assertSame($a->status,$fresh->status);
    $this->assertSame($a->sourceHash(),$fresh->sourceHash());
    $this->assertEquals($target->id,$fresh->category_id);
   }
   $this->assertTrue($service->inspect($prior)['results'][$flagged->id]['requires_review']);
   $this->assertSame('applied',$service->inspect($prior)['status']);
   $this->assertSame(3,$service->apply($group,true)['changed']);
   $this->assertEquals($old->id,$archived->fresh()->category_id);
   $this->assertEquals($old->id,$accepted->fresh()->category_id);
   $this->assertEquals($old->id,$unflagged->fresh()->category_id);
   $this->assertEquals($old->id,$new->fresh()->category_id);
  });
  Http::assertNothingSent();
 }

 public function test_secondary_guard_preserves_missing_content_and_explicit_video_exception():void {
  $article=['id'=>1,'title'=>'London community music festival video','body'=>'','has_video'=>true];
  $result=[1=>['primary'=>'politics','additional'=>[],'requires_review'=>false,'reason'=>'Clear subject.']];
  $this->assertTrue(CategoryClassificationCodec::guard($result,[$article],['politics'])[1]['requires_review']);
  $this->assertFalse(CategoryClassificationCodec::guard($result,[$article],['politics'],true)[1]['requires_review']);
  $article['title']='2020-01-01';
  $this->assertTrue(CategoryClassificationCodec::guard($result,[$article],['politics'],true)[1]['requires_review']);
  $article['title']='London festival video';$article['has_video']=false;
  $this->assertTrue(CategoryClassificationCodec::guard($result,[$article],['politics'],true)[1]['requires_review']);
 }
}
