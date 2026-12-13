<?php
namespace Database\Seeders;

use App\Commercial\LaunchCatalogue as Catalogue;
use App\Hosting\StoragePolicy;
use App\Models\{GlobalAiSetting,Plan,PlanPrice};
use App\Services\GlobalAi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Add versioned drafts, never rewrite existing customer plans or terms. */
final class CommercialCatalogueV2Seeder extends Seeder
{
    public function run(bool $publish=false,bool $applyAiRates=false):void
    {
        if(config('remote.mode'))throw new \RuntimeException('Central platform only.');
        DB::transaction(function()use($publish,$applyAiRates){
            $features=array_merge(['cms'],array_values(array_unique(array_map(fn($kind)=>GlobalAi::feature($kind),GlobalAi::KINDS))));
            foreach(Catalogue::TIERS as $key=>$tier){
                foreach([false,true] as $managed){
                    $code=Catalogue::PREFIX.($managed?'managed-':'software-').$key;
                    $plan=Plan::firstOrCreate(['code'=>$code],[
                        'name'=>$tier['name'].($managed?' — Managed AI':' — Software'),
                        'features'=>$features,'website_limit'=>1,'editor_limit'=>$tier['seats'],
                        'included_ai_daily'=>$managed?$tier['ai']:null,'active'=>false,
                    ]);
                    foreach(Catalogue::prices($tier,$managed) as $period=>$amount){
                        PlanPrice::firstOrCreate(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>$period],['amount_minor'=>$amount]);
                    }
                    if($publish&&!$plan->active)$plan->update(['active'=>true]);
                }
                $name=Catalogue::hostingName($key);
                $policy=StoragePolicy::encode(['storage_type'=>'local','local_allowance_gib'=>$tier['storage'],'cloud_allowance_gib'=>0,'enforce_storage'=>true,'extra_local_pence'=>30]);
                DB::table('hosting_packages')->insertOrIgnore(['name'=>$name,'price_pence'=>$tier['hosting'],'storage_warning_gib'=>null,'storage_policy'=>$policy,'active'=>false,'created_at'=>now(),'updated_at'=>now()]);
                if($publish)DB::table('hosting_packages')->where('name',$name)->where('active',false)->update(['active'=>true,'updated_at'=>now()]);
            }
            foreach(Catalogue::SERVICES as [$name,$kind,$amount,$interval,$description]){
                // A cart item is a reviewed service request, not an automatic entitlement grant.
                DB::table('commercial_products')->insertOrIgnore(['name'=>$name,'kind'=>$kind,'amount_pence'=>$amount,'interval'=>$interval,'description'=>$description,'active'=>false,'created_at'=>now(),'updated_at'=>now()]);
                // Existing products may have negotiated terms. Leave their prices and status untouched.
            }
            if($applyAiRates){
                $record=GlobalAiSetting::whereKey(1)->lockForUpdate()->first();
                $settings=app(GlobalAi::class)->settings();
                $settings['operation_prices_minor']=array_replace($settings['operation_prices_minor']??[],Catalogue::RATES);
                $settings['topup_amounts_minor']=Catalogue::TOPUPS;
                $settings['historical_translation_price_minor']=Catalogue::HISTORICAL_TRANSLATION;
                $record??=new GlobalAiSetting;
                $record->settings=$settings;
                $record->save();
            }
        },3);
    }
}
