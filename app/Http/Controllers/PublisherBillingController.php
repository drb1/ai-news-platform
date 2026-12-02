<?php
namespace App\Http\Controllers;
use App\Billing\{Credits,StripeCheckout};
use App\Models\{BillingOrder,Licence,Organisation,PlanPrice,PublisherAiCredential};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator,Log};
class PublisherBillingController {
 private function org():int{return app(CurrentSite::class)->get()->organisation_id;}
 public function index(Credits $credits,StripeCheckout $stripe){
  $org=$this->org();$lic=Licence::where('organisation_id',$org)->with('plan')->firstOrFail();
  $keys=PublisherAiCredential::where('organisation_id',$org)->first();
  return view('admin.billing',['licence'=>$lic,'balance'=>$credits->balance($org),'enabled'=>$stripe->enabled(),'bundles'=>config('billing.bundles'),'prices'=>PlanPrice::where('plan_id',$lic->plan_id)->where('currency','GBP')->where('amount_minor','>',0)->get(),'orders'=>BillingOrder::where('organisation_id',$org)->latest('id')->paginate(20),'openaiConfigured'=>(bool)$keys?->openai_key,'speechConfigured'=>(bool)$keys?->speech_key,'speechRegion'=>$keys?->speech_region]);
 }
 public function credentials(Request $r){
  // Never flash credentials back into the session on a validation error.
  $v=Validator::make($r->only('mode','openai_key','speech_key','speech_region','clear_openai','clear_speech'),['mode'=>'required|in:disabled,byok,prepaid,platform','openai_key'=>'nullable|string|max:512','speech_key'=>'nullable|string|max:512','speech_region'=>'nullable|regex:/^[a-z0-9]{2,32}$/D','clear_openai'=>'nullable|boolean','clear_speech'=>'nullable|boolean']);
  if($v->fails())return back()->withErrors($v);
  $d=$v->validated();$org=$this->org();
  DB::transaction(function()use($org,$d){
   Organisation::lockForUpdate()->findOrFail($org);$lic=Licence::where('organisation_id',$org)->lockForUpdate()->firstOrFail();
   abort_unless($lic->isActive(),403);
   abort_if($d['mode']==='platform'&&($lic->kind!=='complimentary'||$lic->ai_mode!=='platform'),403,'Shared complimentary access is operator-granted.');
   $keys=PublisherAiCredential::firstOrNew(['organisation_id'=>$org]);
   foreach(['openai','speech'] as $provider){$field=$provider.'_key';if(!empty($d['clear_'.$provider]))$keys->$field=null;elseif(!empty($d[$field]))$keys->$field=$d[$field];}
   if(!empty($d['speech_region']))$keys->speech_region=$d['speech_region'];
   $keys->save();
   $lic->update(['ai_mode'=>$d['mode']]);
  },3);
  return back()->with('notice','AI settings saved. Stored keys are encrypted and never displayed.');
 }
 public function checkout(Request $r,StripeCheckout $stripe){
  $d=$r->validate(['purpose'=>'required|in:software,credits','selection'=>'required|string|max:40']);
  $order=$stripe->order($this->org(),$r->user()->id,$d['purpose'],$d['selection']);
  try{$url=$stripe->session($order,route('billing.index'));return redirect()->away($url);}
  catch(\Throwable $e){Log::warning('Checkout creation requires reconciliation',['order'=>$order->reference,'type'=>get_class($e)]);return back()->withErrors(['purchase'=>'Checkout could not be started. The pending order must be reconciled before retrying a software purchase.']);}
 }
 public function webhook(Request $r,StripeCheckout $stripe){$stripe->webhook($r);return response()->json(['received'=>true]);}
}
