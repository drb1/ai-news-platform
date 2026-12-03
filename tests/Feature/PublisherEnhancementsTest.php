<?php
namespace Tests\Feature;
use App\Models\{Article,Category,PublisherAiCredential,User,Website,AiUsage};
use App\Tenancy\CurrentSite;
use App\Jobs\GenerateNewsAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus,Http,Storage};
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
class PublisherEnhancementsTest extends TestCase {
 use RefreshDatabase;
 private function publisher():array{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'enhancements-owner@example.test','password'=>'testing-password-123']);
  $editor=User::create(['name'=>'Contributor','email'=>'enhancements-contributor@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'contributor']);
  $site->organisation->licence->update(['ai_mode'=>'byok']);
  PublisherAiCredential::create(['organisation_id'=>$site->organisation_id,'openai_key'=>'test-openai-key','speech_key'=>'test-speech-key','speech_region'=>'uksouth','speech_voice'=>'ne-NP-SagarNeural']);
  return [$site,$owner,$editor];
 }
 public function test_thumbnail_generation_requires_review_and_is_private_until_applied():void{
  [$site,$owner,$contributor]=$this->publisher();Storage::fake('local');Bus::fake([GenerateNewsAi::class]);
  $a=app(CurrentSite::class)->run($site,fn()=>Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'thumbnail-test','title'=>'Community news','body'=>'A new community initiative.','status'=>'draft','revision'=>1]));
  $root='http://'.$site->domain.'/newsroom/articles/'.$a->id;
  $this->actingAs($contributor)->post($root.'/ai/thumbnail')->assertForbidden();
  $this->actingAs($owner)->post($root.'/ai/thumbnail')->assertRedirect()->assertSessionHasNoErrors();
  $usage=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('kind','thumbnail')->firstOrFail());
  Bus::assertDispatched(GenerateNewsAi::class);
  $file=UploadedFile::fake()->image('thumbnail.jpg',300,200);
  Http::fake(['https://api.openai.com/v1/images/generations'=>Http::response(['data'=>[['b64_json'=>base64_encode(file_get_contents($file->getPathname()))]]],200)]);
  (new GenerateNewsAi($site->id,$usage->id))->handle();
  [$out,$current]=app(CurrentSite::class)->run($site,fn()=>[$a->outputs()->where('kind','thumbnail')->firstOrFail(),Article::findOrFail($a->id)]);
  $this->assertNull($current->image_path);Storage::disk('local')->assertExists($out->payload['path']);
  $this->get($root.'/outputs/'.$out->id.'/thumbnail')->assertOk()->assertHeader('Content-Type','image/jpeg');
  $this->post($root.'/outputs/'.$out->id.'/apply')->assertRedirect();
  $current=app(CurrentSite::class)->run($site,fn()=>Article::findOrFail($a->id));
  $this->assertSame('AI-generated illustration',$current->image_credit);$this->assertSame($out->payload['path'],$current->image_path);
 }
 public function test_azure_connection_uses_saved_publisher_key_and_voice():void{
  [$site,$owner,$contributor]=$this->publisher();$url='http://'.$site->domain.'/newsroom/billing/speech/test';
  Http::fake(['https://uksouth.tts.speech.microsoft.com/cognitiveservices/voices/list'=>Http::response([['ShortName'=>'ne-NP-SagarNeural'],['ShortName'=>'en-GB-SoniaNeural']],200)]);
  $this->actingAs($contributor)->post($url)->assertForbidden();Http::assertNothingSent();
  $this->actingAs($owner)->post($url)->assertRedirect()->assertSessionHasNoErrors();
  Http::assertSent(fn($request)=>$request->hasHeader('Ocp-Apim-Subscription-Key','test-speech-key'));
 }
 public function test_publisher_information_can_be_updated_by_owner_only():void{
  [$site,$owner,$contributor]=$this->publisher();$url='http://'.$site->domain.'/newsroom/publisher-profile';
  $data=['publisher_name'=>'New publisher name','publisher_tagline'=>'Our community','legal_name'=>'Example Publishing Ltd','contact_phone'=>'0123456789','translation_daily_limit'=>5];
  $this->actingAs($contributor)->post($url,$data)->assertForbidden();
  $this->actingAs($owner)->post($url,$data)->assertRedirect()->assertSessionHasNoErrors();
  $this->assertSame('New publisher name',$site->fresh()->name);$this->assertSame('Example Publishing Ltd',$site->fresh()->publisher_profile['legal_name']);
  $this->get('http://'.$site->domain.'/en/contact')->assertSee('0123456789');
 }
}
