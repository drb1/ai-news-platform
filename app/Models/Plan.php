<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Plan extends Model {protected $fillable=['code','name','features','website_limit','editor_limit','active','included_ai_daily'];public function licences(){return $this->hasMany(Licence::class);}public function billingOrders(){return $this->hasMany(BillingOrder::class);}protected function casts():array{return ['features'=>'array','included_ai_daily'=>'array','active'=>'boolean'];} }
