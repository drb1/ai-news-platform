<?php
namespace App\Http\Controllers;
use App\Models\{GlobalAiSetting,Organisation,PlatformAudit,RemoteServer,Website};
use App\Services\GlobalAi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Validator};
final class GlobalAiController{
 public function index(GlobalAi $ai,Request $request){
  abort_if(config('remote.mode'),404);$s=$ai->settings();
  $configured=['openai'=>(bool)$s['openai_key'],'speech'=>(bool)$s['speech_key']];unset($s['openai_key'],$s['speech_key']);
  $search=$request->query('q','');$search=is_string($search)?mb_substr(trim($search),0,100):'';
  $orgs=Organisation::with(['licence.plan','websites'])->when($search!=='',fn($q)=>$q->where(fn($w)=>$w->whereRaw('LOWER(name) LIKE ?',['%'.mb_strtolower($search).'%'])->orWhereHas('websites',fn($sites)=>$sites->whereRaw('LOWER(domain) LIKE ?',['%'.mb_strtolower($search).'%']))))->orderBy('name')->paginate(25)->withQueryString();
  $policies=DB::table('publisher_ai_policies')->whereIn('organisation_id',$orgs->pluck('id'))->get()->keyBy('organisation_id');
  $usage=DB::table('global_ai_requests')->whereIn('organisation_id',$orgs->pluck('id'))->where('created_at','>=',now()->startOfMonth())->selectRaw('organisation_id, sum(CASE WHEN historical_batch = false THEN units ELSE 0 END) as units, sum(reserved_minor) as reserved_minor, count(*) as attempts')->groupBy('organisation_id')->get()->keyBy('organisation_id');
  $includedUsage=DB::table('global_ai_requests')->whereIn('organisation_id',$orgs->pluck('id'))->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->groupBy('organisation_id','kind')->selectRaw('organisation_id,kind,sum(included_operations) as total')->get()->groupBy('organisation_id');
  $siteIds=$orgs->getCollection()->flatMap(fn($org)=>$org->websites->pluck('id'));
  $editorialUsage=DB::table('ai_usages')->whereIn('website_id',$siteIds)->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())
   ->selectRaw("website_id, SUM(CASE WHEN error_code IS NULL OR error_code NOT IN ('gateway_allowance_exhausted','automatic_translation_waits_for_publication') THEN 1 ELSE 0 END) AS attempts, SUM(CASE WHEN kind = 'translation' AND (error_code IS NULL OR error_code NOT IN ('gateway_allowance_exhausted','automatic_translation_waits_for_publication')) THEN 1 ELSE 0 END) AS translations, SUM(CASE WHEN kind = 'thumbnail' AND (error_code IS NULL OR error_code NOT IN ('gateway_allowance_exhausted','automatic_translation_waits_for_publication')) THEN 1 ELSE 0 END) AS thumbnails, SUM(COALESCE(batch_reserved_tokens,COALESCE(input_tokens,0)+COALESCE(output_tokens,0))) AS tokens")
   ->groupBy('website_id')->get()->keyBy('website_id');
  $dailyGateway=DB::table('global_ai_requests')->whereIn('organisation_id',$orgs->pluck('id'))->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->selectRaw('organisation_id,sum(units) as units')->groupBy('organisation_id')->pluck('units','organisation_id');
  $historicalUsage=DB::table('ai_usages')->whereIn('website_id',$siteIds)->where('historical_batch',true)->where('created_at','>=',now()->startOfDay())->selectRaw('website_id, count(*) as attempts, SUM(COALESCE(batch_reserved_tokens,COALESCE(input_tokens,0)+COALESCE(output_tokens,0))) as tokens')->groupBy('website_id')->get()->keyBy('website_id');
  $historicalStates=DB::table('ai_usages')->whereIn('website_id',$siteIds)->where('historical_batch',true)->selectRaw('website_id,status,count(*) as total')->groupBy('website_id','status')->get()->groupBy('website_id');
  return response()->view('platform.global-ai',['includedUsage'=>$includedUsage,'settings'=>$s,'configured'=>$configured,'organisations'=>$orgs,'policies'=>$policies,'usage'=>$usage,'editorialUsage'=>$editorialUsage,'historicalUsage'=>$historicalUsage,'historicalStates'=>$historicalStates,'dailyGateway'=>$dailyGateway,'wallets'=>DB::table('gateway_credit_entries')->whereIn('organisation_id',$orgs->pluck('id'))->selectRaw('organisation_id,sum(amount_minor) as balance')->groupBy('organisation_id')->pluck('balance','organisation_id')])->header('Cache-Control','private, no-store');
 }
 public function save(Request $r,GlobalAi $ai){
  abort_if(config('remote.mode'),404);
  $rules=['enabled'=>'required|boolean','openai_key'=>'nullable|string|max:512','speech_key'=>'nullable|string|max:512','clear_openai'=>'nullable|boolean','clear_speech'=>'nullable|boolean','openai_model'=>'required|string|regex:/^[a-zA-Z0-9_.-]{1,100}$/D','image_model'=>'required|string|regex:/^[a-zA-Z0-9_.-]{1,100}$/D','speech_region'=>'required|regex:/^[a-z0-9]{2,32}$/D','speech_voice'=>'required|in:ne-NP-HemkalaNeural,ne-NP-SagarNeural','speech_voice_en'=>'required|in:en-GB-SoniaNeural,en-GB-RyanNeural','max_output_tokens'=>'required|integer|min:1000|max:12000','historical_translation_price_minor'=>'sometimes|nullable|integer|min:1|max:100000','topup_amounts_minor'=>'sometimes|array|min:4|max:6','topup_amounts_minor.*'=>'required|integer|distinct|min:500|max:100000','operation_prices_minor'=>'nullable|array:'.implode(',',GlobalAi::KINDS),'operation_prices_minor.*'=>'nullable|integer|min:0|max:100000'];
  $fields=array_values(array_filter(array_keys($rules),static fn(string $field):bool=>!str_contains($field,'*')));
  $v=Validator::make($r->only($fields),$rules);if($v->fails())return redirect()->route('platform.globalAi.index')->withErrors($v);
  $d=$v->validated();DB::transaction(function()use($ai,$d){
   $s=$ai->settings();foreach(['openai','speech'] as $name){if(!empty($d['clear_'.$name]))$s[$name.'_key']=null;elseif(!empty($d[$name.'_key']))$s[$name.'_key']=$d[$name.'_key'];}
   $s=array_replace($s,array_intersect_key($d,array_flip(['enabled','openai_model','image_model','speech_region','speech_voice','speech_voice_en','max_output_tokens'])));if(array_key_exists('historical_translation_price_minor',$d))$s['historical_translation_price_minor']=$d['historical_translation_price_minor']===null?null:(int)$d['historical_translation_price_minor'];if(isset($d['operation_prices_minor']))$s['operation_prices_minor']=array_map('intval',$d['operation_prices_minor']);if(isset($d['topup_amounts_minor']))$s['topup_amounts_minor']=array_values(array_map('intval',$d['topup_amounts_minor']));
   $record=GlobalAiSetting::firstOrNew(['id'=>1]);$record->id=1;$record->settings=$s;$record->save();
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'global_ai.settings_updated','subject_type'=>'GlobalAiSetting','subject_id'=>1,'details'=>['enabled'=>(bool)$s['enabled']]]);
  });return redirect()->route('platform.globalAi.index')->with('notice','Global AI settings saved. No provider credentials are distributed.');
 }
 public function policy(Request $r,Organisation $organisation){
  abort_if(config('remote.mode'),404);$d=$r->validate(['mode'=>'required|in:gateway,byok,disabled,platform','daily_units'=>'required|integer|min:0|max:100000','monthly_units'=>'required|integer|min:0|max:1000000','monthly_budget_minor'=>'nullable|integer|min:0|max:100000000','prepaid_required'=>'nullable|boolean']);
  DB::transaction(function()use($organisation,$d){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);$lic=$org->licence()->lockForUpdate()->firstOrFail();
   abort_if($d['mode']==='platform'&&$lic->kind!=='complimentary'&&!$lic->allowsPlatformAi(),422);$lic->update(['ai_mode'=>$d['mode']]);if($d['mode']!=='platform'&&$lic->grandfathered_platform_ai)$lic->forceFill(['grandfathered_platform_ai'=>false])->save();DB::table('publisher_ai_policies')->updateOrInsert(['organisation_id'=>$org->id],['daily_units'=>$d['daily_units'],'monthly_units'=>$d['monthly_units'],'monthly_budget_minor'=>$d['monthly_budget_minor']??null,'prepaid_required'=>(bool)($d['prepaid_required']??false),'created_at'=>now(),'updated_at'=>now()]);
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'global_ai.policy_updated','subject_type'=>'Organisation','subject_id'=>$org->id,'details'=>$d]);
  });return redirect()->route('platform.globalAi.index')->with('notice','Publisher AI policy saved.');
 }
 public function editorialLimits(Request $r,Website $website){
  abort_if(config('remote.mode')||$website->remote_server_id,404);
  $d=$r->validate(\App\Editorial\AiLimits::RULES+\App\Editorial\HistoricalBatchLimits::RULES);
  DB::transaction(function()use($website,$d){
   $site=Website::lockForUpdate()->findOrFail($website->id);
   abort_if($site->remote_server_id,404);
   $before=\App\Editorial\AiLimits::forSite($site)+['historical'=>\App\Editorial\HistoricalBatchLimits::forSite($site)];
   $site->forceFill(['editorial_ai_limits'=>array_replace($site->editorial_ai_limits??[],[
    'daily_attempts'=>(int)$d['daily_attempts'],'daily_tokens'=>(int)$d['daily_tokens'],'daily_thumbnails'=>(int)$d['daily_thumbnails'],
    'historical_enabled'=>(bool)$d['historical_enabled'],'historical_daily_translations'=>(int)$d['historical_daily_translations'],'historical_daily_tokens'=>(int)$d['historical_daily_tokens'],'historical_batch_size'=>(int)$d['historical_batch_size']
   ]),'translation_daily_limit'=>(int)$d['translation_daily_limit']])->save();
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'global_ai.editorial_limits_updated','subject_type'=>'Website','subject_id'=>$site->id,'details'=>['before'=>$before,'after'=>\App\Editorial\AiLimits::forSite($site)+['historical'=>\App\Editorial\HistoricalBatchLimits::forSite($site)]]]);
  });
  return redirect()->route('platform.globalAi.index')->with('notice','Publisher editorial limits saved. No restart required.');
 }
 public function credit(Request $r,Organisation $organisation){
  abort_if(config('remote.mode'),404);$d=$r->validate(['amount_minor'=>'required|integer|min:1|max:100000000','reference'=>'required|string|regex:/^[A-Za-z0-9_.:-]{1,100}$/D','reason'=>'required|string|max:200','confirm'=>'accepted']);
  DB::transaction(function()use($organisation,$d){app(\App\Billing\GatewayWallet::class)->grant($organisation->id,(int)$d['amount_minor'],$d['reference'],$d['reason']);PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'global_ai.credit_granted','subject_type'=>'Organisation','subject_id'=>$organisation->id,'details'=>['amount_minor'=>$d['amount_minor'],'reference'=>$d['reference'],'reason'=>$d['reason']]]);});
  return redirect()->route('platform.globalAi.index')->with('notice','Manual GBP prepaid credit recorded. This is not payment processing.');
 }
 public function remote(Request $r,GlobalAi $ai){
  abort_if(config('remote.mode'),404);abort_unless($r->isSecure(),403);abort_if(strlen($r->getContent())>300000,413);
  abort_unless(preg_match('/^([a-f0-9-]{36})\.([a-f0-9]{64})$/D',$r->bearerToken()??'',$m),401);
  $s=RemoteServer::where('installation_id',$m[1])->first();abort_unless($s&&$s->enabled&&hash_equals($s->token_hash,hash('sha256',$m[2])),401);
  $d=$r->validate(['domain'=>'required|string|max:253','request_id'=>'required|uuid','kind'=>'required|in:'.implode(',',GlobalAi::KINDS),'payload'=>'required|array']);
  $site=$s->website;abort_unless($site&&$site->domain===$d['domain'],403);
  try{$result=$ai->execute($site,$d['kind'],$d['payload'],$d['request_id']);}
  catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){throw $e;}
  catch(\Throwable){return response()->json(['message'=>'Global AI request failed. No automatic retry.'],502);}
  return response()->json($result)->header('Cache-Control','private, no-store');
 }
}
