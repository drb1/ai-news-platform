<?php
namespace App\Commercial;

use App\Models\{Plan,PlanPrice};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/** Versioned launch offers. GBP amounts are integer pence; NPR is a reviewed regional quote. */
final class LaunchCatalogue
{
    public const PREFIX = 'catalogue-v2-';
    public const TIERS = [
        'starter'=>['name'=>'Starter','seats'=>3,'storage'=>5,'software'=>1200,'annual'=>12000,'lifetime'=>29900,'hosting'=>700,'bundle'=>1900,'bundle_annual'=>19000,'npr'=>1999,'npr_annual'=>19990,'ai'=>['translation'=>3,'summary'=>3,'categorise'=>5,'editor'=>3,'seo'=>0,'social'=>0]],
        'professional'=>['name'=>'Professional','seats'=>10,'storage'=>20,'software'=>2600,'annual'=>26000,'lifetime'=>64900,'hosting'=>1300,'bundle'=>3900,'bundle_annual'=>39000,'npr'=>3999,'npr_annual'=>39990,'ai'=>['translation'=>10,'summary'=>10,'categorise'=>20,'editor'=>10,'seo'=>10,'social'=>10]],
        'business'=>['name'=>'Business','seats'=>25,'storage'=>50,'software'=>5500,'annual'=>55000,'lifetime'=>129900,'hosting'=>2400,'bundle'=>7900,'bundle_annual'=>79000,'npr'=>7999,'npr_annual'=>79990,'ai'=>['translation'=>30,'summary'=>30,'categorise'=>50,'editor'=>25,'seo'=>25,'social'=>25]],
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

    public static function managedTier(string $code): ?string
    {
        $prefix=self::PREFIX.'managed-';
        if(!str_starts_with($code,$prefix))return null;
        $tier=substr($code,strlen($prefix));
        return isset(self::TIERS[$tier])?$tier:null;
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
        $rows=collect();
        foreach(self::TIERS as $key=>$tier){
            $plan=Plan::where('code',self::PREFIX.'managed-'.$key)->where('active',true)->first();
            $host=DB::table('hosting_packages')->where('name',self::hostingName($key))->where('active',true)->first();
            if(!$plan||!$host||$host->price_pence<=0||$plan->included_ai_daily===null)continue;
            $prices=PlanPrice::where('plan_id',$plan->id)->where('currency','GBP')->whereIn('period',['monthly','annual'])->where('amount_minor','>',0)->get()->keyBy('period');
            if(!$prices->has('monthly')||!$prices->has('annual'))continue;
            $storage=\App\Hosting\StoragePolicy::decode($host->storage_policy);
            if(($storage['type']??null)!=='local')continue;
            $rows->push(['tier'=>$key,'name'=>$tier['name'],'plan'=>$plan,'hosting'=>$host,'storage'=>(int)$storage['local_gib'],'prices'=>$prices,
                'monthly'=>(int)$prices['monthly']->amount_minor+(int)$host->price_pence,
                'annual'=>(int)$prices['annual']->amount_minor+12*(int)$host->price_pence,
                'npr'=>$tier['npr'],'npr_annual'=>$tier['npr_annual']]);
        }
        return $rows;
    }
}
