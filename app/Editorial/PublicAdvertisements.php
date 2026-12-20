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
  if(!$attributes->has($key))$attributes->set($key,$this->grouped($slots));
  return $attributes->get($key)->get($placement,collect());
 }

 public function enabledSlots(array $design):array{
  $slots=[];
  foreach(['slots'=>Design::SLOTS,'category_slots'=>Design::CATEGORY_SLOTS,'reader_slots'=>Design::READER_SLOTS,'square_slots'=>Design::SQUARE_SLOTS,'vertical_slots'=>Design::VERTICAL_SLOTS] as $key=>$allowed){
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

 /** Load each campaign once, then assign it to its enabled positions in memory. */
 private function grouped(array $slots):Collection{
  if(!$slots)return collect();
  $ads=Advertisement::visible()->inPlacements($slots)->with('media')->orderByDesc('id')->get();
  $groups=collect();
  foreach($ads as $ad){
   if(!$ad->media||!is_string($ad->destination)||!str_starts_with($ad->destination,'https://')||!filter_var($ad->destination,FILTER_VALIDATE_URL))continue;
   foreach(array_intersect($ad->placementKeys(),$slots) as $slot){
    if(!$groups->has($slot))$groups->put($slot,collect());
    $groups->get($slot)->push($ad);
   }
  }
  return $groups;
 }

 /** Compatibility accessor for callers needing the newest campaign per position. */
 public function select(array $slots):Collection{
  return $this->grouped($slots)->map(fn($ads)=>$ads->first());
 }
}
