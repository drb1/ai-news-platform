<?php
namespace App\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
trait BelongsToWebsite {
 public static function bootBelongsToWebsite():void {
  static::addGlobalScope('website',fn(Builder $query)=>$query->where($query->getModel()->qualifyColumn('website_id'),app(CurrentSite::class)->id()));
  static::saving(function(Model $model){$id=app(CurrentSite::class)->id();if($model->exists&&(int)$model->getOriginal('website_id')!==$id)throw new LogicException('Cross-website write.');if($model->website_id!==null&&(int)$model->website_id!==$id)throw new LogicException('Cross-website write.');$model->website_id=$id;});
  static::deleting(function(Model $model){if((int)$model->website_id!==app(CurrentSite::class)->id())throw new LogicException('Cross-website delete.');});
 }
}
