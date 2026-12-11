<?php
namespace App\Billing;
use App\Models\Plan;
use App\Services\GlobalAi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One plan policy, one gateway ledger, one GBP wallet. Null means legacy billing. */
final class IncludedAiAllowance{
 public const KINDS=['translation','categorise','summary','seo','editor','social'];
 public static function rules():array{
  return ['managed_ai_allowances'=>'sometimes|boolean','included_ai_daily'=>'sometimes|array:'.implode(',',self::KINDS),'included_ai_daily.*'=>'required|integer|min:0|max:1000'];
 }
 public static function normalise(array $data):array{
  if(!array_key_exists('managed_ai_allowances',$data)){unset($data['included_ai_daily']);return $data;}
  $enabled=(bool)$data['managed_ai_allowances'];
  $limits=[];
  foreach(self::KINDS as $kind){
   $n=(int)($data['included_ai_daily'][$kind]??0);
   if($enabled&&$n>0&&!in_array(GlobalAi::feature($kind),$data['features'],true))throw ValidationException::withMessages(['included_ai_daily'=>'Included operations must be licensed: '.$kind]);
   $limits[$kind]=$n;
  }
  unset($data['managed_ai_allowances']);
  $data['included_ai_daily']=$enabled?$limits:null;
  return $data;
 }
 public static function validateFeatures(?array $limits,array $features):void{
  foreach($limits??[] as $kind=>$count)if((int)$count>0&&!in_array(GlobalAi::feature($kind),$features,true))throw ValidationException::withMessages(['included_ai_daily'=>'Included operations must be licensed: '.$kind]);
 }
 public static function managed(?Plan $plan):bool{return $plan!==null&&$plan->included_ai_daily!==null;}
 /** Called inside the existing organisation lock for authoritative reservation. */
 public function quote(int $org,?Plan $plan,string $kind,int $count,int $price,bool $historical=false):array{
  if(!self::managed($plan))return ['managed'=>false,'included'=>0,'paid'=>$count,'charge'=>$price*$count];
  $limit=$historical?0:max(0,(int)($plan->included_ai_daily[$kind]??0));
  $used=$limit?(int)DB::table('global_ai_requests')->where('organisation_id',$org)->where('kind',$kind)->where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->sum('included_operations'):0;
  $included=min($count,max(0,$limit-$used));
  return ['managed'=>true,'included'=>$included,'paid'=>$count-$included,'charge'=>($count-$included)*$price];
 }
}
