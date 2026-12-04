<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RemoteRelease extends Model{
 protected $fillable=['version','image','rollback_safe','available'];
 protected function casts():array{return ['rollback_safe'=>'boolean','available'=>'boolean'];}
}
