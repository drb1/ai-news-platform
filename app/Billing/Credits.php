<?php
namespace App\Billing;
use App\Models\{Organisation,AiCreditEntry,Licence};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class Credits {
 public function balance(int $organisation):int{return (int)AiCreditEntry::where('organisation_id',$organisation)->where('test_mode',true)->sum('units');}
 public function reserve(int $organisation,string $kind,string $reference):void {
  $units=(int)config('billing.operation_units.'.$kind,0);
  if(!app()->environment('local','testing')||!config('billing.test_enabled')||!config('billing.allow_test_ai')||$units<1)throw ValidationException::withMessages(['ai'=>'Sandbox credit usage is disabled.']);
  DB::transaction(function()use($organisation,$kind,$reference,$units){
   Organisation::lockForUpdate()->findOrFail($organisation);
   $lic=Licence::where('organisation_id',$organisation)->lockForUpdate()->firstOrFail();
   if(!$lic->isActive()||$lic->ai_mode!=='prepaid'||!in_array('ai.'.($kind==='thumbnail'?'editor':($kind==='audio_en'?'audio':$kind)),$lic->plan?->features??[],true))throw ValidationException::withMessages(['ai'=>'AI entitlement changed.']);
   if(AiCreditEntry::where('reference',$reference)->exists())throw new \LogicException('Duplicate credit operation.');
   if($this->balance($organisation)<$units)throw ValidationException::withMessages(['ai'=>'Insufficient AI credits.']);
   AiCreditEntry::create(['organisation_id'=>$organisation,'units'=>-$units,'reference'=>$reference,'reason'=>'attempt_'.$kind,'test_mode'=>true]);
  },3);
 }
}
