<?php
namespace App\Commercial;

use App\Models\{BillingOrder,Licence,Organisation,Plan,PlanPrice,Website};
use Illuminate\Support\Facades\{DB,Schema,Cache};
use RuntimeException;

/** Explicit operator-only conversion of three existing publishers. Never changes hosting, provider keys or balances. */
final class FoundingLicenceConversion
{
    public static function publishers():array
    {
        return Website::withoutGlobalScopes()->orderBy('id')->get()->map(function(Website $site){
            $lic=Licence::where('organisation_id',$site->organisation_id)->with('plan')->first();
            return ['domain'=>$site->domain,'name'=>$site->name,'organisation_id'=>$site->organisation_id,'active'=>$site->active,'remote'=>(bool)$site->remote_server_id,
                'licence_kind'=>$lic?->kind,'licence_status'=>$lic?->status,'plan'=>$lic?->plan?->code,'ai_mode'=>$lic?->ai_mode,'staff'=>$site->members()->count()];
        })->all();
    }

    public function convert(array $domains):array
    {
        if(config('remote.mode'))throw new RuntimeException('Central platform only.');
        $domains=array_values(array_unique(array_map(fn($d)=>strtolower(trim($d)),$domains)));
        sort($domains);
        if(count($domains)!==3)throw new RuntimeException('Specify exactly three distinct publisher domains.');
        $actual=Website::withoutGlobalScopes()->pluck('domain')->sort()->values()->all();
        if($actual!==$domains)throw new RuntimeException('Publisher inventory changed; review exact domains before execution.');
        // Keep ongoing batch identity and prevent a conversion while a batch API call is running.
        $locks=[];
        try{
            $sites=Website::withoutGlobalScopes()->whereIn('domain',$domains)->orderBy('id')->get();
            foreach($sites as $site){
                $lock=Cache::lock('historical-translation-batch:'.$site->id,120);
                if(!$lock->get())throw new RuntimeException('Historical translation operation running; retry after completion.');
                $locks[]=$lock;
            }
            return DB::transaction(function()use($sites,$domains){
                $plan=Plan::where('code',LaunchCatalogue::PREFIX.'software-professional')->where('active',true)->lockForUpdate()->first();
                if(!$plan||$plan->included_ai_daily!==null||!PlanPrice::where('plan_id',$plan->id)->where('currency','GBP')->where('period','lifetime')->where('amount_minor',64900)->exists())
                    throw new RuntimeException('Activate the correct Professional software catalogue first.');
                $orgs=$sites->pluck('organisation_id')->unique()->sort()->values();
                if($orgs->count()!==3)throw new RuntimeException('Three separate publisher organisations required.');
                foreach($orgs as $id)Organisation::lockForUpdate()->findOrFail($id);
                $current=Website::withoutGlobalScopes()->orderBy('domain')->lockForUpdate()->get();
                if($current->pluck('domain')->all()!==$domains)throw new RuntimeException('Publisher inventory changed.');
                $result=[];
                foreach($current as $site){
                    if($site->remote_server_id||$site->members()->count()>$plan->editor_limit)throw new RuntimeException('Remote publisher or staff limit requires review: '.$site->domain);
                    $lic=Licence::where('organisation_id',$site->organisation_id)->with('plan')->lockForUpdate()->sole();
                    if(!$lic->plan||array_diff($lic->plan->features??[],$plan->features??[]))throw new RuntimeException('Conversion would remove existing features: '.$site->domain);
                    if(BillingOrder::where('organisation_id',$site->organisation_id)->whereIn('purpose',['software','publisher_package','publisher_renewal'])->whereIn('status',['pending','review'])->exists())
                        throw new RuntimeException('Reconcile outstanding software payment: '.$site->domain);
                    if(DB::table('commercial_orders')->where('provisioned_organisation_id',$site->organisation_id)->whereNotNull('package_quote')->exists())
                        throw new RuntimeException('Existing combined package agreement requires reviewed conversion: '.$site->domain);
                    if($lic->kind==='lifetime'&&(int)$lic->plan_id===(int)$plan->id&&$lic->ends_at===null){
                        $result[]=['domain'=>$site->domain,'status'=>'already_converted','ai_mode'=>$lic->ai_mode];continue;
                    }
                    if($lic->ai_mode==='platform'&&!$lic->allowsPlatformAi())throw new RuntimeException('Invalid legacy shared AI entitlement: '.$site->domain);
                    $legacy=$lic->ai_mode==='platform'&&$lic->allowsPlatformAi();
                    // Removing a managed subscription allowance must not remove its prepaid control.
                    if($lic->ai_mode==='gateway'&&$lic->plan->included_ai_daily!==null){
                        if(!DB::table('publisher_ai_policies')->where('organisation_id',$site->organisation_id)->exists())
                            throw new RuntimeException('Missing gateway policy: '.$site->domain);
                        DB::table('publisher_ai_policies')->where('organisation_id',$site->organisation_id)->update(['prepaid_required'=>true,'updated_at'=>now()]);
                    }
                    $before=$lic->only(['plan_id','kind','ends_at','status','ai_mode']);
                    $lic->forceFill(['plan_id'=>$plan->id,'kind'=>'lifetime','ends_at'=>null,'billing_grace_until'=>null,'grandfathered_platform_ai'=>$legacy])->save();
                    $result[]=['domain'=>$site->domain,'status'=>'converted','licence_status'=>$lic->status,'ai_mode'=>$lic->ai_mode,'grandfathered_platform_ai'=>$legacy,'previous'=>$before,'plan_id'=>$plan->id];
                }
                return $result;
            },3);
        }finally{foreach(array_reverse($locks) as $lock)$lock->release();}
    }

    private static function references(mixed $value,int $plan,array $prices):bool
    {
        if(is_string($value)){
            $decoded=json_decode($value,true);
            if(is_array($decoded))$value=$decoded;
        }
        if(!is_array($value))return false;
        foreach($value as $key=>$child){
            if(in_array($key,['plan_id','previous_plan_id'],true)&&is_numeric($child)&&(int)$child===$plan)return true;
            if(in_array($key,['price_id','plan_price_id'],true)&&is_numeric($child)&&in_array((int)$child,$prices,true))return true;
            if(is_array($child)&&self::references($child,$plan,$prices))return true;
        }
        return false;
    }

    /** Old catalogue entries disappear from new sales. Keep every historical reference. */
    public function cleanup(bool $execute=false):array
    {
        if(config('remote.mode'))throw new RuntimeException('Central platform only.');
        return DB::transaction(function()use($execute){
            if($execute){
                $bundles=LaunchCatalogue::bundles();
                if($bundles->count()!==3||$bundles->contains(fn($b)=>!str_starts_with($b['plan']->code,LaunchCatalogue::PREFIX)))
                    throw new RuntimeException('Activate all three v3 managed bundles first.');
                $professional=Plan::where('code',LaunchCatalogue::PREFIX.'software-professional')->firstOrFail();
                $sites=Website::withoutGlobalScopes()->get();
                if($sites->count()!==3||$sites->pluck('organisation_id')->unique()->count()!==3)throw new RuntimeException('Publisher inventory changed; review before cleanup.');
                foreach($sites as $site){
                    if(!Licence::where('organisation_id',$site->organisation_id)->where('plan_id',$professional->id)->where('kind','lifetime')->whereNull('ends_at')->exists())
                        throw new RuntimeException('Convert existing publishers before cleanup.');
                }
            }
            $out=[];
            foreach(Plan::where('code','not like',LaunchCatalogue::PREFIX.'%')->where('code','not like','private-custom-%')->orderBy('id')->lockForUpdate()->get() as $plan){
                $id=(int)$plan->id;$prices=PlanPrice::where('plan_id',$id)->pluck('id')->map(fn($n)=>(int)$n)->all();
                $reasons=[];
                if($plan->licences()->exists())$reasons[]='licence';
                if($plan->billingOrders()->exists())$reasons[]='billing_order';
                // Respect any additional foreign keys, including a future table not known to this release.
                foreach(Schema::getTables() as $table){
                    $name=$table['name'];
                    if(in_array($name,['plans','plan_prices','licences','billing_orders'],true))continue;
                    if(Schema::hasColumn($name,'plan_id')&&DB::table($name)->where('plan_id',$id)->exists())$reasons[]='reference:'.$name;
                    if($prices&&Schema::hasColumn($name,'plan_price_id')&&DB::table($name)->whereIn('plan_price_id',$prices)->exists())$reasons[]='price_reference:'.$name;
                    foreach(Schema::getForeignKeys($name) as $fk){
                        $target=$fk['foreign_table']??null;
                        if(!in_array($target,['plans','plan_prices'],true))continue;
                        if(count($fk['columns']??[])!==1||($fk['foreign_columns']??[])!==['id']){$reasons[]='unreviewed_reference:'.$name;continue;}
                        $values=$target==='plans'?[$id]:$prices;
                        if($values&&DB::table($name)->whereIn($fk['columns'][0],$values)->exists())$reasons[]='foreign_reference:'.$name;
                    }
                }
                foreach(DB::table('commercial_orders')->select('package_quote','onboarding_details')->cursor() as $order){
                    if(self::references($order->package_quote,$id,$prices)||self::references($order->onboarding_details,$id,$prices)){$reasons[]='commercial_snapshot';break;}
                }
                foreach(Website::withoutGlobalScopes()->cursor() as $site){
                    if(self::references($site->publisher_profile,$id,$prices)){$reasons[]='publisher_snapshot';break;}
                }
                foreach(DB::table('platform_audits')->select('subject_type','subject_id','details')->cursor() as $audit){
                    if((class_basename($audit->subject_type)==='Plan'&&(int)$audit->subject_id===$id)||(class_basename($audit->subject_type)==='PlanPrice'&&in_array((int)$audit->subject_id,$prices,true))||self::references($audit->details,$id,$prices)){$reasons[]='audit_history';break;}
                }
                $action=$plan->licences()->where('status','active')->exists()?'keep':($reasons?'retire':'delete');
                if($execute){
                    if($action==='retire'){if($plan->active)$plan->update(['active'=>false]);}
                    elseif($action==='delete'){PlanPrice::where('plan_id',$id)->delete();$plan->delete();}
                }
                $out[]=['id'=>$id,'code'=>$plan->code,'action'=>$action,'references'=>array_values(array_unique($reasons))];
            }
            return $out;
        },3);
    }
}
