<?php
namespace App\Commercial;
use Illuminate\Support\Facades\DB;
final class CommercialTerms{
 public function latest(){return DB::table('commercial_agreements')->whereNotNull('published_at')->orderByDesc('id')->first();}
 public function promotion(?string $code,int $customer,bool $lock=false):?object{
  if(!$code)return null;
  $q=DB::table('commercial_promotions')->where('code',strtoupper($code))->where('active',true)->where('starts_at','<=',now())->where('ends_at','>',now());
  $p=($lock?$q->lockForUpdate():$q)->first();
  if(!$p||DB::table('commercial_promotion_uses')->where('commercial_promotion_id',$p->id)->where('customer_account_id',$customer)->exists()||DB::table('commercial_promotion_uses')->where('commercial_promotion_id',$p->id)->count()>=$p->max_uses)return null;
  return $p;
 }
 public function discount(object $product,int $quantity,?object $promotion):int{
  return $promotion&&(!$promotion->kind||$promotion->kind===$product->kind)?intdiv((int)$product->amount_pence*$quantity*(int)$promotion->percent,100):0;
 }
 public function snapshot(?object $p):?array{return $p?[(int)$p->id,$p->code,(int)$p->percent,$p->kind]:null;}
}
