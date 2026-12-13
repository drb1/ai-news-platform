<?php
namespace App\Commercial;

use App\Models\PlanPrice;
use Illuminate\Support\Collection;

final class PublicPlanCatalogue
{
    public const PERIODS = ['monthly'=>'Monthly','annual'=>'Annual','lifetime'=>'Lifetime'];
    public const FEATURES = [
        'cms'=>'News CMS','ai.editor'=>'AI writing assistant','ai.summary'=>'Article summaries',
        'ai.translation'=>'Bilingual translation','ai.audio'=>'Audio news','ai.categorise'=>'Automatic categories',
        'ai.seo'=>'SEO assistant','ai.duplicate'=>'Duplicate detection','ai.factcheck'=>'Fact-checking assistant',
        'ai.social'=>'Social media assistant','ai.embedding'=>'Semantic search & recommendations',
        'ai.moderation'=>'Comment moderation',
    ];

    public static function groups(): Collection
    {
        if (config('remote.mode')) return collect();

        $bundles=LaunchCatalogue::bundles();
        $newCatalogue=$bundles->isNotEmpty();
        $prefix=$newCatalogue&&str_starts_with($bundles->first()['plan']->code,LaunchCatalogue::LEGACY_PREFIX)?LaunchCatalogue::LEGACY_PREFIX:LaunchCatalogue::PREFIX;
        $order=array_flip(array_map(fn($key)=>$prefix.'software-'.$key,array_keys(LaunchCatalogue::TIERS)));
        return PlanPrice::query()->with('plan')
            ->whereHas('plan', function($q) use($newCatalogue,$prefix) {
                $q->where('active',true)->where('code','not like','private-custom-%')->where('code','not like',LaunchCatalogue::PREFIX.'managed-%')->where('code','not like',LaunchCatalogue::LEGACY_PREFIX.'managed-%');
                // Old agreements remain active; only the public new-sale catalogue switches.
                if($newCatalogue)$q->where('code','like',$prefix.'software-%');
            })
            ->where('amount_minor','>',0)
            ->whereIn('period',array_keys(self::PERIODS))
            ->whereIn('currency',['GBP','NPR','USD','AUD','EUR'])
            ->orderBy('plan_id')->orderBy('currency')->get()
            ->groupBy('plan_id')->map(function(Collection $prices) {
                $plan=$prices->first()->plan;
                return [
                    'plan'=>$plan,
                    'features'=>collect($plan->features ?? [])->map(fn($f)=>self::FEATURES[$f]??null)->filter()->unique()->values(),
                    'currencies'=>$prices->groupBy('currency')->map(fn(Collection $rows)=>$rows->keyBy('period'))
                        ->sortBy(fn($rows,$currency)=>array_search($currency,['GBP','NPR','USD','AUD','EUR'],true)),
                ];
            })->sortBy(fn($group)=>$newCatalogue?($order[$group['plan']->code]??99):strtolower($group['plan']->name))->values();
    }
}
