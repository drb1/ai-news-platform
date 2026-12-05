<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BillingOrder extends Model {
 protected $fillable=['reference','organisation_id','user_id','plan_id','purpose','period','currency','amount_minor','credits','status','stripe_session','stripe_payment','stripe_subscription','cancel_at_period_end','test_mode','paid_at'];
 protected function casts():array{return ['test_mode'=>'boolean','cancel_at_period_end'=>'boolean','paid_at'=>'datetime','amount_minor'=>'integer','credits'=>'integer'];}
 public function organisation(){return $this->belongsTo(Organisation::class);}
}
