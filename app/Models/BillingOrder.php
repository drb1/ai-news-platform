<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BillingOrder extends Model {
 protected $fillable=['reference','organisation_id','commercial_order_id','hosting_autopay_mandate_id','renewal_terms','user_id','plan_id','purpose','period','currency','amount_minor','credits','status','stripe_session','stripe_payment','test_mode','paid_at'];
 protected function casts():array{return ['renewal_terms'=>'array','test_mode'=>'boolean','paid_at'=>'datetime','amount_minor'=>'integer','credits'=>'integer'];}
 public function organisation(){return $this->belongsTo(Organisation::class);}
}
