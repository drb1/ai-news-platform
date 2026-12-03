<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
class ReaderAccount extends Authenticatable{
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['provider','provider_subject','name','avatar_url'];
 protected $hidden=['provider_subject','remember_token'];
}