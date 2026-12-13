<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsEntry extends Model {
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['type','locale','slug','draft','published','revision','published_at'];
 protected function casts():array{return ['draft'=>'array','published'=>'array','revision'=>'integer','published_at'=>'datetime'];}
 public function scopeVisible($q){return $q->whereNotNull('published_at')->where('published_at','<=',now())->whereNotNull('published');}
}
