<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PlatformAudit extends Model {
 protected $fillable=['user_id','action','subject_type','subject_id','details'];
 protected function casts():array{return ['details'=>'array'];}
 public function actor(){return $this->belongsTo(User::class,'user_id');}
}
