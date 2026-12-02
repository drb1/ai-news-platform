<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Website extends Model {protected $fillable=['organisation_id','name','domain','tagline','active'];protected function casts():array{return ['active'=>'boolean'];}public function organisation(){return $this->belongsTo(Organisation::class);}public function members(){return $this->belongsToMany(User::class,'website_members')->withPivot('role')->withTimestamps();} }
