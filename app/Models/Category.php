<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Category extends Model {use \App\Tenancy\BelongsToWebsite;protected $fillable=['slug','name_ne','name_en'];public function articles(){return $this->hasMany(Article::class);}}
