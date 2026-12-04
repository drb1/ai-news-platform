<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RemoteServer extends Model{
 protected $fillable=['installation_id','name','token_hash','enabled','last_seen_at','metrics','version'];
 protected $hidden=['token_hash'];
 protected $attributes=['enabled'=>true];
 protected function casts():array{return ['enabled'=>'boolean','last_seen_at'=>'datetime','metrics'=>'array'];}
 public function website(){return $this->hasOne(Website::class);}
}
