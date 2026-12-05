<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class Advertisement extends Model {
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['media_asset_id','name','placement','destination','starts_at','ends_at','active','advertiser','contract_currency','contract_minor','contract_reference'];
 protected function casts():array{return ['starts_at'=>'datetime','ends_at'=>'datetime','active'=>'boolean','contract_minor'=>'integer'];}
 public function media(){return $this->belongsTo(MediaAsset::class,'media_asset_id');}
 public function scopeVisible(Builder $q):Builder{return $q->where('active',true)->where('starts_at','<=',now())->where(fn($q)=>$q->whereNull('ends_at')->orWhere('ends_at','>',now()));}
}
