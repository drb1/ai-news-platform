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
 public function grant(int $org,int $amount,string $reference,string $reason):void{
  abort_unless($amount>0&&$amount<=100000000&&preg_match('/^[A-Za-z0-9_.:-]{1,100}$/D',$reference),422);
  DB::transaction(function()use($org,$amount,$reference,$reason){Organisation::lockForUpdate()->findOrFail($org);$ref='operator:'.$reference;abort_if(DB::table('gateway_credit_entries')->where('reference',$ref)->exists(),409,'Reference already used.');DB::table('gateway_credit_entries')->insert(['organisation_id'=>$org,'amount_minor'=>$amount,'reference'=>$ref,'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);});
 }
}
