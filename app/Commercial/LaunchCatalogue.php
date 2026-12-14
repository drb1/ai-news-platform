<?php
namespace App\Commercial;

use App\Models\{Plan,PlanPrice};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/** Versioned launch offers. GBP amounts are integer pence; NPR is a reviewed regional quote. */
final class LaunchCatalogue
{
    public const PREFIX = 'catalogue-v3-';
    public const LEGACY_PREFIX = 'catalogue-v2-';
    public const TIERS = [
        'starter'=>['name'=>'Starter','seats'=>3,'storage'=>5,'software'=>600,'annual'=>6000,'lifetime'=>29900,'hosting'=>700,'bundle'=>950,'bundle_annual'=>9500,'npr'=>999,'npr_annual'=>9995,'ai'=>['translation'=>2,'summary'=>2,'categorise'=>3,'editor'=>2,'seo'=>0,'social'=>0]],
        'professional'=>['name'=>'Professional','seats'=>10,'storage'=>20,'software'=>1300,'annual'=>13000,'lifetime'=>64900,'hosting'=>1300,'bundle'=>1950,'bundle_annual'=>19500,'npr'=>1999,'npr_annual'=>19995,'ai'=>['translation'=>5,'summary'=>5,'categorise'=>10,'editor'=>5,'seo'=>5,'social'=>5]],
        'business'=>['name'=>'Business','seats'=>25,'storage'=>50,'software'=>2750,'annual'=>27500,'lifetime'=>129900,'hosting'=>2400,'bundle'=>3950,'bundle_annual'=>39500,'npr'=>3999,'npr_annual'=>39995,'ai'=>['translation'=>15,'summary'=>15,'categorise'=>25,'editor'=>12,'seo'=>12,'social'=>12]],
    ];
    public const RATES = ['categorise'=>1,'summary'=>2,'seo'=>2,'social'=>2,'duplicate'=>1,'embedding'=>1,'moderation'=>1,'editor'=>5,'translation'=>5,'factcheck'=>10,'audio'=>20,'audio_en'=>20,'thumbnail'=>30];
    public const TOPUPS = [500,1000,2500,5000,10000,25000];
    public const HISTORICAL_TRANSLATION = 2;
    public const SERVICES = [
        ['Additional 10 GiB managed storage','managed',300,'monthly','Reviewed additional storage allowance; capacity and contract changes require approval.'],
        ['Additional staff seat','cms',200,'monthly','Reviewed seat entitlement change for an existing publication.'],
        ['Additional publication','cms',1200,'monthly','Starting price for a reviewed additional publication; hosting and AI may be separate.'],
        ['Custom branded CDN','managed',500,'monthly','Reviewed domain, TLS and CDN configuration.'],
        ['Premium support','managed',2900,'monthly','Starting price; scope and response targets agreed separately.'],
        ['WordPress migration','cms',4900,'once','Starting price; archive size, media and URL recovery quoted after assessment.'],
        ['Custom website design','cms',14900,'once','Starting price; scope agreed separately.'],
        ['Publisher training (one hour)','cms',2500,'once','One hour of scheduled publisher training.'],
        ['Custom development (one hour)','cms',3500,'once','Starting hourly price; scope agreed before work.'],
        ['Managed dedicated VPS','vps',3500,'monthly','Starting price; actual provider resources, costs and management scope quoted separately.'],
    ];

    public static function hostingName(string $tier): string
    {
        return 'Shared '.self::TIERS[$tier]['name'].' (2026)';
    }

    public static function cloudHostingName(string $tier):string
    {
        return 'Cloud '.self::TIERS[$tier]['name'].' (2026)';
    }

    public static function matchesHosting(string $tier,?string $name,?array $policy=null):bool
    {
        if($name===self::hostingName($tier))return $policy===null||($policy['type']??null)==='local';
        if($name===self::cloudHostingName($tier))return $policy===null||($policy['type']??null)==='cloud';
        return false;
    }

    public static function managedTier(string $code): ?string
    {
        foreach([self::PREFIX,self::LEGACY_PREFIX] as $version){
            $prefix=$version.'managed-';
            if(str_starts_with($code,$prefix)){
                $tier=substr($code,strlen($prefix));
                return isset(self::TIERS[$tier])?$tier:null;
            }
        }
        return null;
    }

    /** Monthly hosting remains the agreed contract price. Annual discount is on software. */
    public static function prices(array $tier,bool $managed):array
    {
        return $managed
            ? ['monthly'=>$tier['bundle']-$tier['hosting'],'annual'=>$tier['bundle_annual']-12*$tier['hosting']]
            : ['monthly'=>$tier['software'],'annual'=>$tier['annual'],'lifetime'=>$tier['lifetime']];
    }

    public static function bundles(): Collection
    {
        if(config('remote.mode'))return collect();
        $version=Plan::where('code',self::PREFIX.'managed-professional')->where('active',true)->exists()?self::PREFIX:self::LEGACY_PREFIX;
        $legacyNpr=['starter'=>[1999,19990],'professional'=>[3999,39990],'business'=>[7999,79990]];
        $cloud=DB::table('hosting_packages')->whereIn('name',array_map(fn($key)=>self::cloudHostingName($key),array_keys(self::TIERS)))->where('active',true)->get();
        $useCloud=$cloud->count()===3&&$cloud->every(fn($h)=>(\App\Hosting\StoragePolicy::decode($h->storage_policy)['type']??null)==='cloud'&&$h->price_pence>0);
        $rows=collect();
        foreach(self::TIERS as $key=>$tier){
            $plan=Plan::where('code',$version.'managed-'.$key)->where('active',true)->first();
            $host=DB::table('hosting_packages')->where('name',$useCloud?self::cloudHostingName($key):self::hostingName($key))->where('active',true)->first();
            if(!$plan||!$host||$host->price_pence<=0||$plan->included_ai_daily===null)continue;
            $prices=PlanPrice::where('plan_id',$plan->id)->where('currency','GBP')->whereIn('period',['monthly','annual'])->where('amount_minor','>',0)->get()->keyBy('period');
            if(!$prices->has('monthly')||!$prices->has('annual'))continue;
            $storage=\App\Hosting\StoragePolicy::decode($host->storage_policy);
            if(!is_array($storage)||!self::matchesHosting($key,$host->name,$storage))continue;
            $storageType=$storage['type'];
            $rows->push(['tier'=>$key,'name'=>$tier['name'],'plan'=>$plan,'hosting'=>$host,'storage'=>(int)$storage[$storageType==='cloud'?'cloud_gib':'local_gib'],'storage_type'=>$storageType,'prices'=>$prices,
                'monthly'=>(int)$prices['monthly']->amount_minor+(int)$host->price_pence,
                'annual'=>(int)$prices['annual']->amount_minor+12*(int)$host->price_pence,
                'npr'=>$version===self::PREFIX?$tier['npr']:$legacyNpr[$key][0],'npr_annual'=>$version===self::PREFIX?$tier['npr_annual']:$legacyNpr[$key][1]]);
        }
        return $rows;
    }
}
