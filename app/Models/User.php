<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class User extends Authenticatable {protected $fillable=['name','email','password','role'];protected $hidden=['password','remember_token','platform_totp_secret','platform_totp_step'];protected function casts(): array{return ['password'=>'hashed','must_change_password'=>'boolean','password_setup_pending'=>'boolean','suspended_at'=>'datetime','last_login_at'=>'datetime','session_version'=>'integer','platform_totp_secret'=>'encrypted','platform_totp_step'=>'integer'];}}
