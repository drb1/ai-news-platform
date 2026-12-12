<?php
namespace App\Services;
use App\Models\{GlobalAiSetting,Licence,Organisation,Website};
use App\Editorial\Narration;
use App\Billing\{IncludedAiAllowance,GatewayWallet};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
final class GlobalAi{
 public const KINDS=['editor','summary','translation','categorise','seo','factcheck','social','thumbnail','audio','audio_en','embedding','duplicate','moderation'];
 public static function feature(string $kind):string{return 'ai.'.match($kind){'thumbnail'=>'editor','audio_en'=>'audio',default=>$kind};}
 public function settings():array{
  $defaults=['enabled'=>false,'operation_prices_minor'=>[],'topup_amounts_minor'=>[500,1000,2500,5000],'openai_key'=>config('lnn.openai_key'),'speech_key'=>config('lnn.speech_key'),'speech_region'=>config('lnn.speech_region'),'openai_model'=>config('lnn.openai_model'),'image_model'=>config('lnn.image_model'),'speech_voice'=>config('lnn.speech_voice'),'speech_voice_en'=>config('lnn.speech_voice_en'),'max_output_tokens'=>config('lnn.ai_max_output_tokens',12000)];
  if(config('remote.mode'))return $defaults;
  return array_replace($defaults,GlobalAiSetting::find(1)?->settings??[]);
 }
 public function value(string $key):mixed{return $this->settings()[$key]??null;}
 public static function weight(string $kind):int{return match($kind){'thumbnail'=>10,'audio','audio_en'=>5,'translation'=>3,default=>1};}
 /** Read-only preflight. Authoritative reservation still occurs under the organisation lock in execute(). */
 public function allowanceError(Website $site,string $kind):?string{
  if(config('remote.mode')||$site->remote_server_id)return null;
  $settings=$this->settings();
  if(!$settings['enabled'])return 'Global AI is disabled.';
  if(Narration::isAudio($kind)?empty($settings['speech_key']):empty($settings['openai_key']))return 'Global AI provider is not configured.';
  $policy=DB::table('publisher_ai_policies')->where('organisation_id',$site->organisation_id)->first();
  if(!$policy||$policy->daily_units<=0||$policy->monthly_units<=0)return 'No global AI allowance.';
  $units=self::weight($kind);$price=(int)($settings['operation_prices_minor'][$kind]??0);
  $q=DB::table('global_ai_requests')->where('organisation_id',$site->organisation_id);
  if((clone $q)->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->sum('units')+$units>$policy->daily_units||(clone $q)->where('historical_batch',false)->where('created_at','>=',now()->startOfMonth())->sum('units')+$units>$policy->monthly_units)return 'Global AI allowance exhausted.';
  $lic=Licence::where('organisation_id',$site->organisation_id)->with('plan')->first();
  $quote=app(IncludedAiAllowance::class)->quote($site->organisation_id,$lic?->plan,$kind,1,$price);
  $prepaid=$quote['managed']||$policy->prepaid_required;
  if($quote['paid']>0&&($policy->monthly_budget_minor!==null||$prepaid)&&$price<1)return 'A nonzero operation price is required for monetary controls.';
  if($policy->monthly_budget_minor!==null&&(clone $q)->where('created_at','>=',now()->startOfMonth())->sum('reserved_minor')+$quote['charge']>$policy->monthly_budget_minor)return 'Monthly gateway spending limit reached.';
  if($prepaid&&$quote['charge']>0&&app(GatewayWallet::class)->balance($site->organisation_id)<$quote['charge'])return 'Insufficient prepaid AI balance.';
  return null;
 }
 /** No provider keys, arbitrary URLs, tools, file uploads or model selection from clients. */
 public function execute(Website $site,string $kind,array $payload,string $id,int $articleCount=1,bool $historicalCategory=false):array{
  abort_unless($articleCount>=1&&$articleCount<=10&&($articleCount===1||($kind==='categorise'&&!config('remote.mode')&&!$site->remote_server_id)),422);
  abort_unless(in_array($kind,self::KINDS,true)&&Str::isUuid($id),422);
  abort_if($historicalCategory&&($kind!=='categorise'||config('remote.mode')||$site->remote_server_id),422);
  $settings=$this->settings();abort_unless($settings['enabled'],503,'Global AI is disabled.');
  $audio=Narration::isAudio($kind);$image=$kind==='thumbnail';$embedding=in_array($kind,['embedding','duplicate'],true);$moderation=$kind==='moderation';
  if($audio){
   $title=$payload['title']??null;$body=$payload['body']??null;abort_unless(is_string($title)&&is_string($body)&&mb_strlen($title.$body)<=8000,422);
   $voice=$settings[$kind==='audio_en'?'speech_voice_en':'speech_voice'];$ssml=Narration::ssml($title,$body,$kind==='audio_en',$voice);
   abort_unless($settings['speech_key']&&preg_match('/^[a-z0-9]{2,32}$/D',(string)$settings['speech_region']),503);
  }else{
   abort_unless($settings['openai_key'],503);
   if($image){$prompt=$payload['prompt']??null;abort_unless(is_string($prompt)&&mb_strlen($prompt)<=6000&&in_array($payload['size']??null,['1024x1536','1536x1024'],true),422);}
   elseif($embedding||$moderation){$input=$payload['input']??null;abort_unless(is_string($input)&&mb_strlen($input)<=($moderation?1500:4000),422);}
   else{
    $input=$payload['input']??null;$instructions=$payload['instructions']??null;$schema=$payload['text']['format']['schema']??null;
    abort_unless(is_string($input)&&mb_strlen($input)<=40000&&is_string($instructions)&&mb_strlen($instructions)<=4000&&is_array($schema)&&strlen(json_encode($schema))<=50000&&($schema['type']??null)==='object',422);
   }
  }
  $org=$site->organisation_id;$units=self::weight($kind)*$articleCount;$price=(int)($settings['operation_prices_minor'][$kind]??0);
  $row=DB::transaction(function()use($org,$site,$kind,$id,$units,$price,$articleCount,$historicalCategory){
   Organisation::lockForUpdate()->findOrFail($org);$fresh=Website::findOrFail($site->id);$lic=Licence::where('organisation_id',$org)->with('plan')->firstOrFail();
   abort_unless($lic->isActive()&&$lic->ai_mode==='gateway'&&in_array(self::feature($kind),$lic->plan?->features??[],true),403,'Global AI is not authorised for this publisher.');
   if($fresh->remote_server_id)abort_unless($fresh->remoteServer?->enabled,403);
   else abort_unless($fresh->active,403);
   $policy=DB::table('publisher_ai_policies')->where('organisation_id',$org)->first();
   abort_unless($policy&&$policy->daily_units>0&&$policy->monthly_units>0,403,'No global AI allowance.');
   $q=DB::table('global_ai_requests')->where('organisation_id',$org);
   abort_if((clone $q)->where('request_id',$id)->exists(),409,'Request already recorded; no automatic retry.');
   abort_if((clone $q)->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->sum('units')+$units>$policy->daily_units||(clone $q)->where('historical_batch',false)->where('created_at','>=',now()->startOfMonth())->sum('units')+$units>$policy->monthly_units,429,'Global AI allowance exhausted.');
   $quote=app(IncludedAiAllowance::class)->quote($org,$lic->plan,$kind,$articleCount,$price,$historicalCategory||$articleCount>1);
   $prepaid=$quote['managed']||$policy->prepaid_required;
   $financial=$policy->monthly_budget_minor!==null||$prepaid;
   abort_if($quote['paid']>0&&$financial&&$price<1,403,'A nonzero operation price is required for monetary controls.');
   $price=$quote['charge'];
   if($policy->monthly_budget_minor!==null)abort_if((clone $q)->where('created_at','>=',now()->startOfMonth())->sum('reserved_minor')+$price>$policy->monthly_budget_minor,429,'Monthly gateway spending limit reached.');
   if($prepaid&&$price>0)app(GatewayWallet::class)->debit($org,$price,$id);
   return DB::table('global_ai_requests')->insertGetId(['organisation_id'=>$org,'request_id'=>$id,'kind'=>$kind,'units'=>$units,'reserved_minor'=>$price,'included_operations'=>$quote['included'],'prepaid_debit'=>(bool)($prepaid&&$price>0),'status'=>'started','created_at'=>now(),'updated_at'=>now()]);
  });
  try{
   $http=Http::withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(100);
   if($audio){
    $r=$http->withHeaders(['Ocp-Apim-Subscription-Key'=>$settings['speech_key'],'X-Microsoft-OutputFormat'=>'audio-24khz-96kbitrate-mono-mp3','User-Agent'=>'AI-News-Platform'])->withBody($ssml,'application/ssml+xml')->post('https://'.$settings['speech_region'].'.tts.speech.microsoft.com/cognitiveservices/v1')->throw();
    $bytes=$r->body();if(strlen($bytes)<100||strlen($bytes)>16*1024*1024)throw new \RuntimeException('Invalid audio response.');
    $result=['audio'=>base64_encode($bytes),'voice'=>$voice];
   }else{
    $http=$http->withToken($settings['openai_key'])->acceptJson();
    if($image)$result=$http->post('https://api.openai.com/v1/images/generations',['model'=>$settings['image_model'],'prompt'=>$prompt,'size'=>$payload['size'],'quality'=>'medium','n'=>1,'output_format'=>'jpeg','output_compression'=>85])->throw()->json();
    elseif($embedding)$result=$http->post('https://api.openai.com/v1/embeddings',['model'=>'text-embedding-3-small','dimensions'=>256,'input'=>$input])->throw()->json();
    elseif($moderation)$result=$http->post('https://api.openai.com/v1/moderations',['model'=>'omni-moderation-latest','input'=>$input])->throw()->json();
    else{$model=$settings['openai_model'];$extra=$kind==='translation'&&preg_match('/^gpt-5-mini(?:-\d{4}-\d{2}-\d{2})?$/D',$model)?['reasoning'=>['effort'=>'minimal']]:[];
     $result=$http->post('https://api.openai.com/v1/responses',['model'=>$model,'store'=>false,'max_output_tokens'=>max(1000,min(12000,(int)$settings['max_output_tokens'])),'instructions'=>$instructions,'input'=>$input,'text'=>['format'=>['type'=>'json_schema','name'=>'news_output','strict'=>true,'schema'=>$schema]]]+$extra)->throw()->json();}
   }
   if(!is_array($result)||strlen(json_encode($result,JSON_THROW_ON_ERROR))>24*1024*1024)throw new \RuntimeException('Invalid provider response.');
   DB::table('global_ai_requests')->where('id',$row)->update(['status'=>'generated','input_tokens'=>$result['usage']['input_tokens']??$result['usage']['prompt_tokens']??null,'output_tokens'=>$result['usage']['output_tokens']??null,'updated_at'=>now()]);
   return $result;
  }catch(\Throwable $e){
   DB::table('global_ai_requests')->where('id',$row)->update(['status'=>'failed','updated_at'=>now()]);
   // A timeout can still incur provider charges. Retain reserved units and never retry automatically.
   throw new \RuntimeException('Global AI provider request failed.');
  }
 }
 public function request(Licence $lic,string $kind,array $payload):array{
  $site=app(CurrentSite::class)->get();abort_unless((int)$lic->organisation_id===(int)$site->organisation_id&&$lic->isActive()&&$lic->ai_mode==='gateway',403);
  $id=(string)Str::uuid();if(!config('remote.mode'))return $this->execute($site,$kind,$payload,$id);
  $lease=app(\App\Hosting\RemoteLease::class)->stored();abort_unless(($lease['ai_mode']??null)==='gateway',403);
  $url=rtrim((string)config('remote.control_url'),'/');$parts=parse_url($url);
  abort_unless(is_array($parts)&&($parts['scheme']??'')==='https'&&\App\Tenancy\PlatformDomains::validHost((string)($parts['host']??''))&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['query'])&&!isset($parts['fragment'])&&empty($parts['path']),403);
  $r=Http::acceptJson()->withToken((string)config('remote.token'))->withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(120)->post($url.'/platform-admin/remote-ai',['domain'=>$site->domain,'request_id'=>$id,'kind'=>$kind,'payload'=>$payload])->throw();
  if(strlen($r->body())>24*1024*1024||!is_array($r->json()))throw new \RuntimeException('Invalid gateway response.');
  return $r->json();
 }
}
