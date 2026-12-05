<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class GlobalAiSetting extends Model{
 protected $fillable=['settings'];protected $hidden=['settings'];
 protected function casts():array{return ['settings'=>'encrypted:array'];}
}
