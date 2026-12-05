<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class PublisherStorageProfile extends Model{
 protected $fillable=['website_id','uuid','purpose','provider','bucket','region','account','credentials'];
 protected $hidden=['credentials'];
 protected function casts():array{return ['credentials'=>'encrypted:array'];}
}
