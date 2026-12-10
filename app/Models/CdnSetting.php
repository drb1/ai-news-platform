<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CdnSetting extends Model{
 protected $fillable=['zone_id','zone_name','token','origin_ipv4','auto_dns'];
 protected $hidden=['token'];
 protected function casts():array{return ['token'=>'encrypted','auto_dns'=>'boolean'];}
}
