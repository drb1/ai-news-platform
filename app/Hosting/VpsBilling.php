<?php
namespace App\Hosting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
final class VpsBilling{
 public function issueDue(int $limit=100):int{
  if(config('remote.mode'))return 0;
  $today=now('UTC')->toDateString();$count=0;
  $ids=DB::table('hosting_allocations')->where('kind','resale')->where('state','confirmed')->whereNotNull('next_bill_on')->where('next_bill_on','<=',$today)->orderBy('next_bill_on')->orderBy('id')->limit(max(1,min(500,$limit)))->pluck('id');
  foreach($ids as $id)$count+=DB::transaction(function()use($id,$today){
   $pool=DB::table('hosting_allocations')->where('id',$id)->value('hosting_pool_id');
   if(!$pool)return 0;
   DB::table('hosting_pools')->where('id',$pool)->lockForUpdate()->first();
   $a=DB::table('hosting_allocations')->where('id',$id)->lockForUpdate()->first();
   if(!$a||$a->kind!=='resale'||$a->state!=='confirmed'||!$a->next_bill_on||$a->next_bill_on>$today)return 0;
   $start=CarbonImmutable::parse($a->next_bill_on,'UTC')->startOfDay();$end=$a->billing_interval==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow();
   $amount=(int)$a->monthly_price_pence*($a->billing_interval==='annual'?12:1);
   $issued=$amount>0?DB::table('hosting_vps_invoices')->insertOrIgnore(['hosting_allocation_id'=>$id,'period_start'=>$start->toDateString(),'period_end'=>$end->toDateString(),'amount_pence'=>$amount,'state'=>'open','created_at'=>now(),'updated_at'=>now()]):0;
   if($issued){$customer=DB::table('customer_allocations')->where('hosting_allocation_id',$id)->value('customer_account_id');if($customer)app(\App\Commercial\CustomerNotices::class)->queue((int)$customer,'vps:'.$id.':'.$start->toDateString(),'New VPS statement','A new dedicated hosting statement is available.');}
   DB::table('hosting_allocations')->where('id',$id)->update(['next_bill_on'=>$end->toDateString(),'updated_at'=>now()]);
   return $issued;
  },3);
  return $count;
 }
}
