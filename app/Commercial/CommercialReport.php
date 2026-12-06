<?php
namespace App\Commercial;
use Illuminate\Support\Facades\DB;
final class CommercialReport{
 public function read():array{
  $start=now('UTC')->startOfMonth();$end=$start->copy()->addMonth();
  $cash=0;$outstanding=0;$billed=0;$monthly=[];
  foreach(['hosting_invoices','hosting_vps_invoices'] as $table){
   $cash+=(int)DB::table($table)->where('state','paid')->where('paid_at','>=',$start)->where('paid_at','<',$end)->sum('amount_pence');
   $outstanding+=(int)DB::table($table)->where('state','open')->sum('amount_pence');
   $billed+=(int)DB::table($table)->where('period_start','>=',$start->toDateString())->where('period_start','<',$end->toDateString())->sum('amount_pence');
  }
  $shared=(int)DB::table('hosting_contracts')->join('websites','websites.id','=','hosting_contracts.publisher_site_id')->where('websites.active',true)->whereNull('websites.remote_server_id')->whereNotNull('next_bill_on')->sum('monthly_price_pence');
  $vps=(int)DB::table('hosting_allocations')->where('kind','resale')->where('state','confirmed')->whereNotNull('next_bill_on')->sum('monthly_price_pence');
  $cost=(int)DB::table('hosting_pools')->sum('monthly_cost_pence');
  return compact('start','cash','outstanding','billed','shared','vps','cost')+['contribution'=>$shared+$vps-$cost,'orders'=>DB::table('commercial_orders')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status')];
 }
}
