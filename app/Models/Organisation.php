<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Organisation extends Model {protected $fillable=['name','slug'];public function websites(){return $this->hasMany(Website::class);}public function licence(){return $this->hasOne(Licence::class);} }
