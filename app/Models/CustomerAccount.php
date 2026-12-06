<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
final class CustomerAccount extends Authenticatable{
 protected $attributes=['active'=>true,'session_version'=>0,'verification_required'=>false];
 protected $fillable=['name','email','password','active','setup_hash','setup_until','session_version'];
 protected $hidden=['password','setup_hash','totp_secret','totp_step'];
 protected function casts():array{return ['password'=>'hashed','active'=>'boolean','setup_until'=>'datetime','session_version'=>'integer','verification_required'=>'boolean','email_verified_at'=>'datetime','totp_secret'=>'encrypted','totp_step'=>'integer'];}
}
