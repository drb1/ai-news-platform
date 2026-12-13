<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Licence extends Model {protected $fillable=['organisation_id','plan_id','kind','status','starts_at','ends_at','billing_grace_until','updates_until','hosting_until','ai_mode'];protected function casts():array{return ['starts_at'=>'datetime','ends_at'=>'datetime','billing_grace_until'=>'datetime','updates_until'=>'datetime','hosting_until'=>'datetime','grandfathered_platform_ai'=>'boolean'];}public function plan(){return $this->belongsTo(Plan::class);}public function organisation(){return $this->belongsTo(Organisation::class);}public function allowsPlatformAi():bool{
 return $this->ai_mode==='platform'&&($this->kind==='complimentary'||($this->kind==='lifetime'&&!config('remote.mode')&&(bool)$this->grandfathered_platform_ai));
}
public function isActive():bool{
 if(!app(\App\Hosting\RemoteLease::class)->permits($this)||$this->status!=='active'||!$this->starts_at||$this->starts_at->gt(now()))return false;
 if($this->kind!=='subscription')return $this->ends_at===null||$this->ends_at->gt(now());
 if(!$this->ends_at)return false;
 if($this->ends_at->gt(now()))return true;
 return !config('remote.mode')&&config('billing.subscription_lifecycle_enabled')&&app()->environment('production')&&config('lnn.deployment_role')==='production'
  &&$this->billing_grace_until!==null&&$this->billing_grace_until->gt(now())&&$this->billing_grace_until->lte($this->ends_at->copy()->addDays(30));
} }
