<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RemoteServer extends Model{
 protected $fillable=['installation_id','name','token_hash','enabled','last_seen_at','metrics','version','desired_release_id','operation_revision','desired_config','operation_report'];
 protected $hidden=['token_hash'];
 protected $attributes=['enabled'=>true];
 protected function casts():array{return ['enabled'=>'boolean','last_seen_at'=>'datetime','metrics'=>'array','operation_revision'=>'integer','desired_config'=>'array','operation_report'=>'array'];}
 public function desiredRelease(){return $this->belongsTo(RemoteRelease::class,'desired_release_id');}
 public function website(){return $this->hasOne(Website::class);}
}
