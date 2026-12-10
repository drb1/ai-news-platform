<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class Advertisement extends Model {
 use \App\Tenancy\BelongsToWebsite;
 protected $hidden=['report_share_hash'];
 protected $fillable=['media_asset_id','name','placement','additional_placements','destination','starts_at','ends_at','active','advertiser','contract_currency','contract_minor','contract_reference'];
 protected function casts():array{return ['starts_at'=>'datetime','ends_at'=>'datetime','active'=>'boolean','contract_minor'=>'integer','additional_placements'=>'array'];}
 public function media(){return $this->belongsTo(MediaAsset::class,'media_asset_id');}
 /** Primary placement remains compatible with existing records and imports. */
 public function placementKeys():array{
  return array_values(array_unique(array_filter(array_merge([$this->placement],$this->additional_placements??[]),fn($slot)=>is_string($slot)&&$slot!=='')));
 }
 public function scopeInPlacements(Builder $q,array $slots):Builder{
  return $q->where(function(Builder $group)use($slots){
   $group->whereIn('placement',$slots);
   foreach($slots as $slot)$group->orWhereJsonContains('additional_placements',$slot);
  });
 }
 public function campaignStatus():string{
  if(!$this->active)return 'paused';
  if($this->ends_at&&$this->ends_at->lte(now()))return 'expired';
  if($this->starts_at->gt(now()))return 'scheduled';
  return 'running';
 }
 public function scopeFilterCampaignStatus(Builder $q,string $status):Builder{
  return match($status){
   'paused'=>$q->where('active',false),
   'expired'=>$q->where('active',true)->whereNotNull('ends_at')->where('ends_at','<=',now()),
   'scheduled'=>$q->where('active',true)->where('starts_at','>',now())->where(fn($b)=>$b->whereNull('ends_at')->orWhere('ends_at','>',now())),
   'running'=>$q->visible(),
   default=>$q
  };
 }
 public function scopeVisible(Builder $q):Builder{return $q->where('active',true)->where('starts_at','<=',now())->where(fn($q)=>$q->whereNull('ends_at')->orWhere('ends_at','>',now()));}
}
