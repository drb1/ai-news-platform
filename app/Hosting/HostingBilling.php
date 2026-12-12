<?php
namespace App\Hosting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class HostingBilling{
 /** One due period per contract per invocation; never charge a payment method. */
 public function issueDue(int $limit=100):int{
  if(config('remote.mode'))return 0;
  $today=now('UTC')->toDateString();$count=0;
  $ids=DB::table('hosting_contracts')->join('websites','websites.id','=','hosting_contracts.publisher_site_id')->where('websites.active',true)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('commercial_orders as co')->join('billing_orders as bo','bo.commercial_order_id','=','co.id')->whereColumn('co.provisioned_organisation_id','websites.organisation_id')->whereColumn('bo.organisation_id','websites.organisation_id')->where('bo.purpose','publisher_package')->where('bo.test_mode',false)->where('bo.status','paid'))->whereNull('websites.remote_server_id')->whereNotNull('next_bill_on')->where('next_bill_on','<=',$today)->orderBy('next_bill_on')->orderBy('hosting_contracts.id')->limit(max(1,min(500,$limit)))->pluck('hosting_contracts.id');
  foreach($ids as $id)$count+=DB::transaction(function()use($id,$today){
   $siteId=DB::table('hosting_contracts')->where('id',$id)->value('publisher_site_id');
   $site=DB::table('websites')->where('id',$siteId)->lockForUpdate()->first();
   $c=DB::table('hosting_contracts')->where('id',$id)->lockForUpdate()->first();
   if(!$site||!$c||!$site->active||$site->remote_server_id||!$c->next_bill_on||$c->next_bill_on>$today)return 0;
   if(\App\Commercial\PackageRenewal::ownsHosting((int)$site->organisation_id))return 0;
   $start=CarbonImmutable::parse($c->next_bill_on,'UTC')->startOfDay();
   $end=$c->billing_interval==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow();
   $amount=(int)$c->monthly_price_pence*($c->billing_interval==='annual'?12:1);
   $issued=$amount>0?DB::table('hosting_invoices')->insertOrIgnore(['hosting_contract_id'=>$id,'period_start'=>$start->toDateString(),'period_end'=>$end->toDateString(),'amount_pence'=>$amount,'state'=>'open','created_at'=>now(),'updated_at'=>now()]):0;
   if($issued){$customer=DB::table('customer_organisations')->where('organisation_id',$site->organisation_id)->value('customer_account_id');if($customer)app(\App\Commercial\CustomerNotices::class)->queue((int)$customer,'shared:'.$id.':'.$start->toDateString(),'New hosting statement','A new publisher hosting statement is available.');}
   DB::table('hosting_contracts')->where('id',$id)->update(['next_bill_on'=>$end->toDateString(),'updated_at'=>now()]);
   return $issued;
  },3);
  return $count;
 }
 public function statement(int $siteId):array{
  $c=DB::table('hosting_contracts')->where('publisher_site_id',$siteId)->first();
  return ['contract'=>$c,'invoices'=>$c?DB::table('hosting_invoices')->where('hosting_contract_id',$c->id)->latest('period_start')->limit(24)->get():collect()];
 }
}
