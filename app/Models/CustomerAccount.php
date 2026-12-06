<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
final class CustomerAccount extends Authenticatable{
 protected $attributes=['active'=>true,'session_version'=>0];
 protected $fillable=['name','email','password','active','setup_hash','setup_until','session_version'];
 protected $hidden=['password','setup_hash'];
 protected function casts():array{return ['password'=>'hashed','active'=>'boolean','setup_until'=>'datetime','session_version'=>'integer'];}
}
