<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class ArticleRevision extends Model{
 use \App\Tenancy\BelongsToWebsite;
 const FIELDS=['source_language','title','body','body_format','category_id','additional_category_ids','author_name','seo_description','image_path','image_credit','inline_media','youtube_id','featured','is_short'];
 protected $fillable=['article_id','user_id','revision','snapshot'];
 protected function casts():array{return ['snapshot'=>'array'];}
 public function actor(){return $this->belongsTo(User::class,'user_id');}
}