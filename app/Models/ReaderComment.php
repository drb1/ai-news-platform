<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReaderComment extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['article_id','reader_account_id','parent_id','body','status','ai_screen'];
 protected function casts():array{return ['ai_screen'=>'array'];}
 public function reader(){return $this->belongsTo(ReaderAccount::class,'reader_account_id');}
 public function replies(){return $this->hasMany(self::class,'parent_id');}
 public function article(){return $this->belongsTo(Article::class);}
}