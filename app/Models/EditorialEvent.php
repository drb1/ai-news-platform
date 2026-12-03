<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EditorialEvent extends Model {
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['article_id','user_id','action','from_status','to_status','revision'];
 public function actor(){return $this->belongsTo(User::class,'user_id');}
}
