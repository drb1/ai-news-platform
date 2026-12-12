<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Category extends Model {use \App\Tenancy\BelongsToWebsite;protected static function booted():void {
 static::saving(function(Category $category){
  if($category->isDirty('slug') && \Illuminate\Support\Facades\Schema::hasTable('category_retirements') && app(\App\Services\CategoryRetirement::class)->retiredSlug((string)$category->slug)){
   throw \Illuminate\Validation\ValidationException::withMessages(['slug'=>'This category URL has been retired. Choose a new slug.']);
  }
 });
} protected $fillable=['slug','name_ne','name_en'];public function articles(){return $this->hasMany(Article::class);}}
