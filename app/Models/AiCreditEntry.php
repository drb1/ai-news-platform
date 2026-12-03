<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiCreditEntry extends Model {
 protected $fillable=['organisation_id','units','reference','reason','test_mode'];
 protected function casts():array{return ['test_mode'=>'boolean','units'=>'integer'];}
}
