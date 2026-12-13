<?php
namespace Database\Seeders;

use App\Hosting\StoragePolicy;
use App\Models\{Plan,PlanPrice};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Insert missing catalogue entries only. Never replace agreed customer terms. */
final class PlatformSeeder extends Seeder {
 public function run():void {
  if(config('remote.mode')){
   // Preserve the previous remote initialization fallback. Never seed central commercial packages here.
   Plan::firstOrCreate(['code'=>'standard'],['name'=>'Standard','features'=>['cms','ai.editor','ai.summary','ai.translation','ai.audio'],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
   return;
  }
  // Once the new catalogue exists, do not recreate retired legacy offers on central reseeding.
  if(Plan::where('code','like',\App\Commercial\LaunchCatalogue::PREFIX.'%')->exists()){
   app(CommercialCatalogueV2Seeder::class)->run();return;
  }
  DB::transaction(function(){
   $essential=['cms','ai.summary','ai.translation'];
   $professional=array_merge($essential,['ai.editor','ai.audio','ai.categorise','ai.seo','ai.social','ai.moderation']);
   foreach([
    ['essential','Essential',5,$essential,['monthly'=>999,'annual'=>9900,'lifetime'=>30000]],
    ['professional','Professional',10,$professional,['monthly'=>1999,'annual'=>19900,'lifetime'=>50000]],
   ] as [$code,$name,$editors,$features,$prices]){
    $plan=Plan::firstOrCreate(['code'=>$code],['name'=>$name,'features'=>$features,'website_limit'=>1,'editor_limit'=>$editors,'active'=>true]);
    // Do not reactivate retired versions or overwrite operator-edited prices.
    if(!$plan->active)continue;
    foreach($prices as $period=>$amount)PlanPrice::firstOrCreate(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>$period],['amount_minor'=>$amount]);
   }
   // Two reusable software tiers × existing hosting choice = four commercial offers.
   // Drafts only: operator reviews price and provider cost before opening sales.
   $aiFeatures=array_merge(['cms'],array_values(array_unique(array_map(fn($kind)=>\App\Services\GlobalAi::feature($kind),\App\Services\GlobalAi::KINDS))));
   foreach([
    ['software-core','Software',5,['cms'],null,['monthly'=>1900,'annual'=>19000,'lifetime'=>49900]],
    ['software-managed-ai','Software + AI',10,$aiFeatures,['translation'=>10,'categorise'=>30,'summary'=>20,'seo'=>10,'editor'=>10,'social'=>5],['monthly'=>3900,'annual'=>39000]],
   ] as [$code,$name,$editors,$features,$included,$prices]){
    $plan=Plan::firstOrCreate(['code'=>$code],['name'=>$name,'features'=>$features,'included_ai_daily'=>$included,'website_limit'=>1,'editor_limit'=>$editors,'active'=>false]);
    if($plan->wasRecentlyCreated)foreach($prices as $period=>$amount)PlanPrice::firstOrCreate(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>$period],['amount_minor'=>$amount]);
   }
   // Agreed hosting tiers. For new rows use local original-media allowances.
   // New cloud/hybrid variants remain retired until the operator sets/approves pricing.
   foreach([
    ['Starter',299,'local',5,0,true],
    ['Professional',499,'local',15,0,true],
    ['Business',999,'local',30,0,true],
    ['Cloud Starter',299,'cloud',0,25,false],
    ['Cloud Professional',499,'cloud',0,50,false],
    ['Cloud Business',999,'cloud',0,100,false],
    ['Hybrid Business',999,'hybrid',20,100,false],
   ] as [$name,$price,$type,$local,$cloud,$active]){
    if(DB::table('hosting_packages')->where('name',$name)->exists())continue;
    $policy=StoragePolicy::encode(['storage_type'=>$type,'local_allowance_gib'=>$local,'cloud_allowance_gib'=>$cloud,'enforce_storage'=>true]);
    DB::table('hosting_packages')->insertOrIgnore(['name'=>$name,'price_pence'=>$price,'storage_warning_gib'=>null,'storage_policy'=>$policy,'active'=>$active,'created_at'=>now(),'updated_at'=>now()]);
   }
  },3);
 }
}
