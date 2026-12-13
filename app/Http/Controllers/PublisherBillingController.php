<?php
namespace App\Http\Controllers;
use App\Billing\{Credits,StripeCheckout};
use App\Models\{BillingOrder,Licence,Organisation,PlanPrice,PublisherAiCredential};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator,Log,Http};
class PublisherBillingController {
 private function org():int{return app(CurrentSite::class)->get()->organisation_id;}
 public function index(Credits $credits,StripeCheckout $stripe){
  $org=$this->org();$lic=Licence::where('organisation_id',$org)->with('plan')->firstOrFail();
  $keys=PublisherAiCredential::where('organisation_id',$org)->first();
  $includedDaily=!config('remote.mode')&&$lic->ai_mode==='gateway'?($lic->plan?->included_ai_daily??[]):[];
  $includedUsed=$includedDaily?DB::table('global_ai_requests')->where('organisation_id',$org)->where('created_at','>=',now()->startOfDay())->where('historical_batch',false)->groupBy('kind')->selectRaw('kind,sum(included_operations) as total')->pluck('total','kind'):collect();
  $gatewayEligible=!config('remote.mode')&&$lic->isActive()&&$lic->ai_mode==='gateway'&&(\App\Billing\IncludedAiAllowance::managed($lic->plan)||DB::table('publisher_ai_policies')->where('organisation_id',$org)->where('prepaid_required',true)->exists());
  $gatewayEntries=!config('remote.mode')?DB::table('gateway_credit_entries')->where('organisation_id',$org)->latest('id')->paginate(20,['*'],'wallet'):null;
  return view('admin.billing',['gatewayTopupsEnabled'=>$gatewayEligible&&$stripe->gatewayLiveEnabled(),'gatewayAmounts'=>$stripe->topupAmounts(),'gatewayRateCard'=>!config('remote.mode')&&$lic->ai_mode==='gateway'?app(\App\Services\GlobalAi::class)->value('operation_prices_minor'):null,'historicalTranslationRate'=>!config('remote.mode')&&$lic->ai_mode==='gateway'?(app(\App\Services\GlobalAi::class)->value('historical_translation_price_minor')??(app(\App\Services\GlobalAi::class)->value('operation_prices_minor')['translation']??null)):null,'gatewayEntries'=>$gatewayEntries,'includedDaily'=>$includedDaily,'includedUsed'=>$includedUsed,'licence'=>$lic,'balance'=>$credits->balance($org),'gatewayBalance'=>config('remote.mode')?null:app(\App\Billing\GatewayWallet::class)->balance($org),'enabled'=>!config('remote.mode')&&$stripe->enabled(),'bundles'=>config('billing.bundles'),'prices'=>PlanPrice::where('plan_id',$lic->plan_id)->where('currency','GBP')->where('amount_minor','>',0)->get(),'orders'=>BillingOrder::where('organisation_id',$org)->latest('id')->paginate(20),'openaiConfigured'=>(bool)$keys?->openai_key,'speechConfigured'=>(bool)$keys?->speech_key,'speechRegion'=>$keys?->speech_region,'speechVoice'=>$keys?->speech_voice??config('lnn.speech_voice'),'speechVoiceEn'=>$keys?->speech_voice_en??config('lnn.speech_voice_en')]);
 }
 public function credentials(Request $r){
  // Never flash credentials back into the session on a validation error.
  $v=Validator::make($r->only('mode','openai_key','speech_key','speech_region','speech_voice','speech_voice_en','clear_openai','clear_speech'),['mode'=>'required|in:disabled,byok,prepaid,platform,gateway','openai_key'=>'nullable|string|max:512','speech_key'=>'nullable|string|max:512','speech_region'=>'nullable|regex:/^[a-z0-9]{2,32}$/D','speech_voice'=>'nullable|in:ne-NP-HemkalaNeural,ne-NP-SagarNeural','speech_voice_en'=>'nullable|in:en-GB-SoniaNeural,en-GB-RyanNeural','clear_openai'=>'nullable|boolean','clear_speech'=>'nullable|boolean']);
  if($v->fails())return back()->withErrors($v);
  $d=$v->validated();$org=$this->org();
  DB::transaction(function()use($org,$d){
   Organisation::lockForUpdate()->findOrFail($org);$lic=Licence::where('organisation_id',$org)->lockForUpdate()->firstOrFail();
   abort_unless($lic->isActive(),403);
   abort_if($d['mode']==='platform'&&!$lic->allowsPlatformAi(),403,'Shared complimentary access is operator-granted.');
   abort_if($d['mode']==='gateway'&&$lic->ai_mode!=='gateway',403,'Global AI access is operator-granted.');
   $keys=PublisherAiCredential::firstOrNew(['organisation_id'=>$org]);
   foreach(['openai','speech'] as $provider){$field=$provider.'_key';if(!empty($d['clear_'.$provider]))$keys->$field=null;elseif(!empty($d[$field]))$keys->$field=$d[$field];}
   if(!empty($d['speech_region']))$keys->speech_region=$d['speech_region'];
   if(!empty($d['speech_voice']))$keys->speech_voice=$d['speech_voice'];
   if(!empty($d['speech_voice_en']))$keys->speech_voice_en=$d['speech_voice_en'];
   $keys->save();
   $lic->update(['ai_mode'=>$d['mode']]);if($d['mode']!=='platform'&&$lic->grandfathered_platform_ai)$lic->forceFill(['grandfathered_platform_ai'=>false])->save();
  },3);
  return back()->with('notice','AI settings saved. Stored keys are encrypted and never displayed.');
 }
 public function testSpeech(){
  $lic=Licence::where('organisation_id',$this->org())->with('plan')->firstOrFail();
  abort_unless($lic->isActive()&&in_array('ai.audio',$lic->plan?->features??[],true)&&$lic->ai_mode==='byok',403,'Enable own API keys and a licensed audio feature first.');
  $keys=PublisherAiCredential::where('organisation_id',$this->org())->first();
  $region=$keys?->speech_region;$voice=$keys?->speech_voice??config('lnn.speech_voice');$voiceEn=$keys?->speech_voice_en??config('lnn.speech_voice_en');
  if(!$keys?->speech_key||!preg_match('/^[a-z0-9]{2,32}$/D',(string)$region))return back()->withErrors(['speech'=>'Save your Azure Speech key and resource region first.']);
  try{
   $response=Http::withHeaders(['Ocp-Apim-Subscription-Key'=>$keys->speech_key])->acceptJson()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false])->get('https://'.$region.'.tts.speech.microsoft.com/cognitiveservices/voices/list');
   if(!$response->successful())return back()->withErrors(['speech'=>'Azure rejected the connection (HTTP '.$response->status().'). Check key, region and resource access.']);
   $voices=$response->json();$names=is_array($voices)?collect($voices)->pluck('ShortName'):collect();
   if(!$names->contains($voice)||!$names->contains($voiceEn))return back()->withErrors(['speech'=>'Azure connected, but one or both selected voices are not listed for this region. Change the voice or check resource access.']);
   return back()->with('notice','Azure Speech connected successfully; '.$voice.' and '.$voiceEn.' are available. No audio was generated.');
  }catch(\Throwable $e){Log::warning('Azure Speech connection check failed',['organisation_id'=>$this->org(),'exception'=>get_class($e)]);return back()->withErrors(['speech'=>'Could not connect to Azure Speech. Check credentials and network connectivity.']);}
 }
 public function checkout(Request $r,StripeCheckout $stripe){
  if(config('remote.mode'))return back()->withErrors(['purchase'=>'Manage your software licence through the central platform. Use your own AI provider keys locally.']);
  $d=$r->validate(['purpose'=>'required|in:software,credits,gateway_credits','selection'=>'required|string|max:40']);
  $order=$stripe->order($this->org(),$r->user()->id,$d['purpose'],$d['selection']);
  try{$url=$stripe->session($order,route('billing.index'));return redirect()->away($url);}
  catch(\Throwable $e){Log::warning('Checkout creation requires reconciliation',['order'=>$order->reference,'type'=>get_class($e)]);return back()->withErrors(['purchase'=>'Checkout could not be started. The pending order must be reconciled before starting another purchase.']);}
 }
 public function webhook(Request $r,StripeCheckout $stripe){$stripe->webhook($r);return response()->json(['received'=>true]);}
}
