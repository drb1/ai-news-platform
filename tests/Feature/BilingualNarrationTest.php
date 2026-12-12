<?php
namespace Tests\Feature;
use App\Models\{Article,Category,PublisherAiCredential,User,Website,AiUsage};
use App\Tenancy\CurrentSite;
use App\Jobs\GenerateNewsAi;
use App\Editorial\Narration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus,Http,Storage};
use Tests\TestCase;
final class BilingualNarrationTest extends TestCase{
 use RefreshDatabase;
 public function test_both_editions_have_separate_reviewed_narration_and_translation_changes_invalidate_target_audio():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Narration editor','email'=>'narration@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $site->organisation->licence->update(['ai_mode'=>'byok']);
  PublisherAiCredential::create(['organisation_id'=>$site->organisation_id,'speech_key'=>'test-speech-key','speech_region'=>'norwayeast','speech_voice'=>'ne-NP-SagarNeural','speech_voice_en'=>'en-GB-RyanNeural']);
  Storage::fake('local');Bus::fake([GenerateNewsAi::class]);
  $a=app(CurrentSite::class)->run($site,fn()=>Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'voice-test','title'=>'समाचार','body'=>"पहिलो अनुच्छेद।\n\nदोस्रो अनुच्छेद।",'body_format'=>'plain','status'=>'published','published_at'=>now()->subMinute(),'revision'=>1]));
  $base='http://'.$site->domain;$root=$base.'/newsroom/articles/'.$a->id;$public=$base.'/news/'.$a->slug.'/audio';
  $this->actingAs($owner)->post($root.'/ai/audio_en')->assertRedirect()->assertSessionHasErrors('ai');
  $translation=app(CurrentSite::class)->run($site,fn()=>$a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'English news','body'=>'First paragraph. Second paragraph.','language'=>'en'],'approved_at'=>now()]));
  Http::fake(['https://norwayeast.tts.speech.microsoft.com/cognitiveservices/v1'=>Http::response(str_repeat('a',1024),200,['Content-Type'=>'audio/mpeg'])]);
  foreach(['audio','audio_en'] as $kind){
   $this->post($root.'/ai/'.$kind)->assertRedirect()->assertSessionHasNoErrors();
   $usage=app(CurrentSite::class)->run($site,fn()=>AiUsage::where('kind',$kind)->latest('id')->firstOrFail());
   (new GenerateNewsAi($site->id,$usage->id))->handle();
  }
  [$ne,$en]=app(CurrentSite::class)->run($site,fn()=>[$a->outputs()->where('kind','audio')->firstOrFail(),$a->outputs()->where('kind','audio_en')->firstOrFail()]);
  $this->assertNotSame($ne->payload['path'],$en->payload['path']);
  foreach([$ne,$en] as $out)Storage::disk('local')->assertExists($out->payload['path']);
  Http::assertSent(fn($r)=>str_contains($r->body(),'ne-NP-SagarNeural')&&str_contains($r->body(),'पहिलो अनुच्छेद')&&$r->hasHeader('X-Microsoft-OutputFormat','audio-24khz-96kbitrate-mono-mp3'));
  Http::assertSent(fn($r)=>str_contains($r->body(),'en-GB-RyanNeural')&&str_contains($r->body(),'English news'));
  $this->get($public.'?edition=en')->assertNotFound();
  $this->get($public.'?edition=ne')->assertNotFound();
  foreach([$ne,$en] as $out){
   $this->get($root.'/outputs/'.$out->id.'/audio')->assertOk();
   $this->post($root.'/outputs/'.$out->id.'/approve')->assertRedirect();
  }
  $this->get($public.'?edition=en')->assertOk()->assertHeader('Content-Type','audio/mpeg');
  $this->get($public.'?edition=ne')->assertOk()->assertHeader('Content-Type','audio/mpeg');
  $this->get($base.'/en/news/'.$a->slug)->assertSee('ENGLISH AUDIO')->assertSee('Synthetic narration.')->assertSee('edition=en',false);
  $this->get($base.'/news/'.$a->slug)->assertSee('नेपाली अडियो')->assertSee('कृत्रिम आवाजमा वाचन।')->assertSee('edition=ne',false);
  $this->post($root.'/outputs/'.$translation->id.'/revoke')->assertRedirect();
  $this->get($public.'?edition=en')->assertNotFound();
  $this->get($public.'?edition=ne')->assertOk();
 }
 public function test_ssml_preserves_text_and_escapes_markup():void{
  $xml=Narration::ssml('News & updates','<script>example</script>'."\nSecond paragraph",true,'en-GB-SoniaNeural');
  $this->assertStringContainsString('News &amp; updates',$xml);
  $this->assertStringContainsString('&lt;script&gt;',$xml);
  $this->assertStringContainsString('650ms',$xml);
  $this->assertStringContainsString('360ms',$xml);
  $doc=new \DOMDocument();$this->assertTrue($doc->loadXML($xml,LIBXML_NONET));
 }
}
