<?php
namespace App\Billing;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
final class GatewayWallet{
 public function balance(int $org):int{return (int)DB::table('gateway_credit_entries')->where('organisation_id',$org)->sum('amount_minor');}
 /** Must be called within the same transaction holding the organisation row lock. */
 public function debit(int $org,int $amount,string $id):void{
  abort_unless($amount>0&&$this->balance($org)>=$amount,429,'Insufficient prepaid AI balance.');
  DB::table('gateway_credit_entries')->insert(['organisation_id'=>$org,'amount_minor'=>-$amount,'reference'=>'gateway:'.$org.':'.$id,'reason'=>'Reserved gateway charge','created_at'=>now(),'updated_at'=>now()]);
 }
 /** Called only after verified live Stripe payment, inside the existing organisation lock. */
 public function creditPayment(int $org,int $amount,string $payment):void{
  abort_unless($amount>=500&&$amount<=100000&&preg_match('/^pi_[A-Za-z0-9_]{1,100}$/D',$payment),422);
  $ref='stripe:'.$payment;
  $existing=DB::table('gateway_credit_entries')->where('reference',$ref)->first();
  if($existing){
   abort_unless((int)$existing->organisation_id===$org&&(int)$existing->amount_minor===$amount,409,'Payment reference already used.');
   return;
  }
  DB::table('gateway_credit_entries')->insert(['organisation_id'=>$org,'amount_minor'=>$amount,'reference'=>$ref,'reason'=>'Verified Stripe AI credit purchase','created_at'=>now(),'updated_at'=>now()]);
 }
 /** Append only the change to a payment's cumulative refund/dispute reserve.
  * Organisation row lock is required. A negative balance is intentional if credits were spent.
  */
 public function adjustPayment(int $org,string $payment,int $original,int $target):void{
  abort_unless(preg_match('/^pi_[A-Za-z0-9_]{1,100}$/D',$payment)&&$original>=500&&$target>=0&&$target<=$original,422);
  $prefix='stripe-adjust:'.hash('sha256',$payment).':';
  // Hash prefix has no SQL wildcard characters. Unique references preserve immutable history.
  $current=-(int)DB::table('gateway_credit_entries')->where('organisation_id',$org)->where('reference','like',$prefix.'%')->sum('amount_minor');
  abort_unless($current>=0&&$current<=$original,409);
  if($current===$target)return;
  DB::table('gateway_credit_entries')->insert(['organisation_id'=>$org,'amount_minor'=>$current-$target,'reference'=>$prefix.\Illuminate\Support\Str::uuid(),'reason'=>$target>$current?'Stripe refund or dispute reserve':'Stripe refund/dispute reserve released','created_at'=>now(),'updated_at'=>now()]);
 }
 public function grant(int $org,int $amount,string $reference,string $reason):void{
  abort_unless($amount>0&&$amount<=100000000&&preg_match('/^[A-Za-z0-9_.:-]{1,100}$/D',$reference),422);
  DB::transaction(function()use($org,$amount,$reference,$reason){Organisation::lockForUpdate()->findOrFail($org);$ref='operator:'.$reference;abort_if(DB::table('gateway_credit_entries')->where('reference',$ref)->exists(),409,'Reference already used.');DB::table('gateway_credit_entries')->insert(['organisation_id'=>$org,'amount_minor'=>$amount,'reference'=>$ref,'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);});
 }
}
