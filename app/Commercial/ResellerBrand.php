<?php
namespace App\Commercial;
use Illuminate\Support\Facades\DB;
use App\Models\CustomerAccount;
final class ResellerBrand{
 public static function for(?CustomerAccount $a):?object{
  if(!$a)return null;
  return DB::table('commercial_resellers')->where('active',true)->where(fn($q)=>$q->where('owner_customer_id',$a->id)->when($a->commercial_reseller_id,fn($q)=>$q->orWhere('id',$a->commercial_reseller_id)))->first(['brand','accent','support_email','owner_customer_id']);
 }
}
