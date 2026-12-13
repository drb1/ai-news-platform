<?php
namespace App\Services;
use App\Models\{Website,Organisation,Licence};
use Illuminate\Support\Facades\DB;
use App\Billing\GatewayWallet;
use RuntimeException;
final class HistoricalGatewayReservation{
 // Called inside the same transaction as local article reservations.
 // Separate article/token quotas are enforced by the caller under the website lock.
 // Financial caps remain shared across all gateway lanes.
 public function reserve(Website $site,string $group,int $count):void{
  if($count<1||$count>100||config('remote.mode')||$site->remote_server_id||!$site->active)throw new RuntimeException('Invalid historical gateway reservation.');
  Organisation::lockForUpdate()->findOrFail($site->organisation_id);
  $lic=Licence::where('organisation_id',$site->organisation_id)->with('plan')->firstOrFail();
  if(!$lic->isActive()||$lic->ai_mode!=='gateway'||!in_array('ai.translation',$lic->plan?->features??[],true))throw new RuntimeException('Historical translation is not licensed.');
  $settings=app(GlobalAi::class)->settings();
  if(!$settings['enabled']||empty($settings['openai_key']))throw new RuntimeException('Global AI is unavailable.');
  $policy=DB::table('publisher_ai_policies')->where('organisation_id',$site->organisation_id)->first();
  if(!$policy||$policy->daily_units<=0||$policy->monthly_units<=0)throw new RuntimeException('No global AI allowance.');
  $q=DB::table('global_ai_requests')->where('organisation_id',$site->organisation_id);
  if((clone $q)->where('request_id',$group)->exists())throw new RuntimeException('Batch already reserved.');
  $price=(int)($settings['historical_translation_price_minor']??$settings['operation_prices_minor']['translation']??0)*$count;
  $prepaid=\App\Billing\IncludedAiAllowance::managed($lic->plan)||$policy->prepaid_required;
  if(($prepaid||$policy->monthly_budget_minor!==null)&&$price<1)throw new RuntimeException('Configure a positive translation price for monetary controls.');
  if($policy->monthly_budget_minor!==null&&(clone $q)->where('created_at','>=',now()->startOfMonth())->sum('reserved_minor')+$price>$policy->monthly_budget_minor)throw new RuntimeException('Monthly gateway spending limit reached.');
  if($prepaid)app(GatewayWallet::class)->debit($site->organisation_id,$price,$group);
  DB::table('global_ai_requests')->insert(['organisation_id'=>$site->organisation_id,'request_id'=>$group,'kind'=>'translation','historical_batch'=>true,'units'=>3*$count,'reserved_minor'=>$price,'prepaid_debit'=>(bool)$prepaid,'status'=>'started','created_at'=>now(),'updated_at'=>now()]);
 }
 public function settle(Website $site,string $group):void{
  $rows=DB::table('ai_usages')->where('website_id',$site->id)->where('batch_group',$group);
  $totals=(clone $rows)->selectRaw('SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens')->first();
  DB::table('global_ai_requests')->where('organisation_id',$site->organisation_id)->where('request_id',$group)->where('historical_batch',true)->update(['status'=>(clone $rows)->where('status','generated')->exists()?'generated':'failed','input_tokens'=>$totals->input_tokens,'output_tokens'=>$totals->output_tokens,'updated_at'=>now()]);
 }
}
