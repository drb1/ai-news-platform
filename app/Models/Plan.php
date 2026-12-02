<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Plan extends Model {protected $fillable=['code','name','features','website_limit','editor_limit','active'];protected function casts():array{return ['features'=>'array','active'=>'boolean'];} }
