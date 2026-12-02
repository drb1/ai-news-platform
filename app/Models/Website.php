<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Website extends Model {protected $fillable=['organisation_id','name','domain','tagline','active','publisher_profile','auto_translation','translation_daily_limit'];protected function casts():array{return ['active'=>'boolean','publisher_profile'=>'array','auto_translation'=>'boolean','translation_daily_limit'=>'integer'];}public function organisation(){return $this->belongsTo(Organisation::class);}public function members(){return $this->belongsToMany(User::class,'website_members')->withPivot('role')->withTimestamps();} }
