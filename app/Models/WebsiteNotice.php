<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
final class WebsiteNotice extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['title','body','media_asset_id','video_url','link_url','rank','active','starts_at','ends_at'];
 protected function casts():array{return ['rank'=>'integer','active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];}
 public function media(){return $this->belongsTo(MediaAsset::class,'media_asset_id');}
 public function scopeVisible(Builder $q):Builder{return $q->where('active',true)->where(fn($b)=>$b->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($b)=>$b->whereNull('ends_at')->orWhere('ends_at','>',now()));}
}
