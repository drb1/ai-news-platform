<?php
namespace App\Editorial;

use App\Models\Advertisement;
use App\Tenancy\CurrentSite;
use App\Themes\{Design,HomepageBuilder};
use Illuminate\Support\Collection;

/** One live, tenant-scoped snapshot per request; no campaign state cached across requests. */
final class PublicAdvertisements{
 public function banner(string $placement,array $design):?Advertisement{
  return $this->banners($placement,$design)->first();
 }

 /** One tenant-scoped live query for every active campaign, not just the newest winner. */
 public function banners(string $placement,array $design):Collection{
  $slots=$this->enabledSlots($design);
  if(!in_array($placement,$slots,true))return collect();
  $key='public.ads.all.'.app(CurrentSite::class)->id().'.'.hash('sha256',json_encode($slots,JSON_THROW_ON_ERROR));
  $attributes=request()->attributes;
  if(!$attributes->has($key))$attributes->set($key,Advertisement::visible()->inPlacements($slots)->with('media')->orderByDesc('id')->get()->filter(fn($ad)=>$ad->media!==null)->flatMap(fn($ad)=>array_map(fn($slot)=>['slot'=>$slot,'ad'=>$ad],array_values(array_intersect($ad->placementKeys(),$slots))))->groupBy('slot')->map(fn($entries)=>$entries->pluck('ad')));
  return $attributes->get($key)->get($placement,collect());
 }

 public function enabledSlots(array $design):array{
  $slots=[];
  foreach(['slots'=>Design::SLOTS,'category_slots'=>Design::CATEGORY_SLOTS,'reader_slots'=>Design::READER_SLOTS,'square_slots'=>Design::SQUARE_SLOTS] as $key=>$allowed){
   $configured=$design[$key]??[];
   if(is_array($configured))foreach($allowed as $slot)if(in_array($slot,$configured,true))$slots[]=$slot;
  }
  if(HomepageBuilder::enabled($design)){
   $slots=array_values(array_filter($slots,fn($slot)=>!str_starts_with($slot,'home_')));
   $slots=array_merge($slots,array_keys(HomepageBuilder::placements($design)));
  }
  $slots=array_values(array_unique($slots));
  sort($slots,SORT_STRING);
  return $slots;
 }

 public function select(array $slots):Collection{
  if(!$slots)return collect();
  $now=now();
  $visible=Advertisement::query()->whereIn('placement',$slots)->where('active',true)->where('starts_at','<=',$now)->where(fn($q)=>$q->whereNull('ends_at')->orWhere('ends_at','>',$now));
  if(!config('lnn.public_ad_selection',true)){
   return $visible->with('media')->latest('id')->get()->unique('placement')->keyBy('placement');
  }
  // SQL chooses only the same latest-ID winner per enabled placement.
  // Both the inner and outer query apply the model's website global scope.
  $winners=(clone $visible)->selectRaw('MAX(advertisements.id)')->groupBy('advertisements.placement')->toBase();
  return Advertisement::query()->whereIn('advertisements.id',$winners)->with('media')->get()->keyBy('placement');
 }
}
