<?php
namespace App\Commercial;
use App\Billing\IncludedAiAllowance;
use App\Hosting\StoragePolicy;
use App\Models\{Plan,PlanPrice};
use Illuminate\Support\Facades\DB;

final class PublisherPackageQuote{
 public static function name(bool $hosting,bool $ai):string{
  return match([$hosting,$ai]){[false,false]=>'Software',[true,false]=>'Software + Hosting',[false,true]=>'Software + AI',[true,true]=>'All Services'};
 }
 public static function build(int $priceId,?int $hostingId,?string $hostingInterval,bool $lock=false):array{
  abort_if(config('remote.mode'),404);
  $candidate=PlanPrice::findOrFail($priceId);
  $planQuery=Plan::where('active',true)->where('code','not like','private-custom-%');
  $plan=($lock?$planQuery->lockForUpdate():$planQuery)->findOrFail($candidate->plan_id);
  $priceQuery=PlanPrice::where('plan_id',$plan->id);
  $price=($lock?$priceQuery->lockForUpdate():$priceQuery)->findOrFail($priceId);
  $ai=IncludedAiAllowance::managed($plan);
  abort_unless(in_array('cms',$plan->features??[],true)&&$price->amount_minor>0&&in_array($price->period,['monthly','annual','lifetime'],true)&&in_array($price->currency,['GBP','NPR','USD','AUD','EUR'],true),422);
  abort_if($ai&&$price->period==='lifetime',422,'Managed AI requires recurring terms.');
  $hosting=null;
  if($hostingId!==null){
   abort_unless($price->currency==='GBP'&&in_array($hostingInterval,['monthly','annual'],true),422,'Hosting requires GBP and a recurring interval.');
   $query=DB::table('hosting_packages')->where('id',$hostingId)->where('active',true);
   $h=($lock?$query->lockForUpdate():$query)->first();abort_unless($h&&$h->price_pence>0,404);
   $hosting=['id'=>(int)$h->id,'name'=>$h->name,'monthly_pence'=>(int)$h->price_pence,'interval'=>$hostingInterval,'first_period_pence'=>(int)$h->price_pence*($hostingInterval==='annual'?12:1),'storage_policy'=>StoragePolicy::decode($h->storage_policy),'storage_warning_gib'=>$h->storage_warning_gib===null?null:(int)$h->storage_warning_gib];
  }
  $tier=LaunchCatalogue::managedTier($plan->code);
  if($tier!==null){
   abort_unless($ai&&$hosting&&is_array($hosting['storage_policy'])&&LaunchCatalogue::matchesHosting($tier,$hosting['name'],$hosting['storage_policy'])&&$hostingInterval===$price->period,422,'Choose the matching managed hosting tier and billing interval.');
  }
  return ['package'=>self::name($hosting!==null,$ai),'plan_id'=>(int)$plan->id,'plan_name'=>$plan->name,'price_id'=>(int)$price->id,'currency'=>$price->currency,'software_period'=>$price->period,'software_amount_minor'=>(int)$price->amount_minor,'features'=>array_values($plan->features??[]),'website_limit'=>(int)$plan->website_limit,'editor_limit'=>(int)$plan->editor_limit,'included_ai_daily'=>$plan->included_ai_daily,'hosting'=>$hosting];
 }
 public static function refresh(array $quote,bool $lock=false):array{
  return self::build((int)$quote['price_id'],$quote['hosting']['id']??null,$quote['hosting']['interval']??null,$lock);
 }
}
