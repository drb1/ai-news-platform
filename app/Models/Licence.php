<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Licence extends Model {protected $fillable=['organisation_id','plan_id','kind','status','starts_at','ends_at','updates_until','hosting_until','ai_mode'];protected function casts():array{return ['starts_at'=>'datetime','ends_at'=>'datetime','updates_until'=>'datetime','hosting_until'=>'datetime'];}public function plan(){return $this->belongsTo(Plan::class);}public function organisation(){return $this->belongsTo(Organisation::class);}public function isActive():bool{return $this->status==='active'&&$this->starts_at!==null&&$this->starts_at->lte(now())&&($this->kind==='subscription'?($this->ends_at!==null&&$this->ends_at->gt(now())):($this->ends_at===null||$this->ends_at->gt(now())));} }
