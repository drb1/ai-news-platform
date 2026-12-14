<?php
namespace App\Commercial;
use App\Billing\StripeCheckout;
use App\Hosting\HostingAutopay;
use App\Models\{BillingOrder,CustomerAccount,Licence,Organisation,Website,PlanPrice};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Log,Cache};

final class SubscriptionLifecycle{
 public function enabled():bool{return !config('remote.mode')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&config('billing.subscription_lifecycle_enabled')&&app(StripeCheckout::class)->renewalLiveEnabled();}
 public static function graceDays():int{return max(0,min(30,(int)config('billing.subscription_grace_days',7)));}
 public static function reminderDays():array{
  $raw=array_map('trim',explode(',',(string)config('billing.subscription_reminder_days','7,3,0')));
  $days=array_map('intval',array_filter($raw,fn($n)=>preg_match('/^[0-9]{1,2}$/D',$n)===1));
  return array_values(array_unique(array_filter($days,fn($n)=>$n>=0&&$n<=14)));
 }
 public function save(object $order,array $details):void{DB::table('commercial_orders')->where('id',$order->id)->update(['onboarding_details'=>json_encode($details,JSON_THROW_ON_ERROR),'updated_at'=>now()]);}
 public function owned(int $customer,int $id):object{
  $candidate=DB::table('commercial_orders')->where('id',$id)->where('customer_account_id',$customer)->where('status','fulfilled')->first();
  abort_unless($candidate&&$candidate->provisioned_organisation_id&&$candidate->package_quote,404);
  Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
  $o=DB::table('commercial_orders')->where('id',$id)->where('customer_account_id',$customer)->where('status','fulfilled')->lockForUpdate()->first();
  abort_unless($o&&(int)$o->provisioned_organisation_id===(int)$candidate->provisioned_organisation_id&&DB::table('customer_organisations')->where('customer_account_id',$customer)->where('organisation_id',$o->provisioned_organisation_id)->exists(),403);
  return $o;
 }
 public function options(object $o):array{
  if(!$this->enabled()||!$o->package_quote||$o->status!=='fulfilled')return [];
  try{
   $t=app(PackageRenewal::class)->terms($o,false,true);
   $details=json_decode($o->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
   $quote=$details['current_quote']??json_decode($o->package_quote,true,512,JSON_THROW_ON_ERROR);
   $plans=PlanPrice::where('currency','GBP')->whereIn('period',['monthly','annual'])->where('amount_minor','>',0)->whereIn('plan_id',\App\Models\Plan::where('active',true)->where('code','not like','private-custom-%')->select('id'))->orderBy('amount_minor')->limit(50)->get();
   $choices=[];$members=Website::findOrFail($t['site_id'])->members()->count();
   foreach($plans as $price){
    if((int)$price->id===(int)$quote['price_id'])continue;
    $plan=\App\Models\Plan::find($price->plan_id);
    if(!$plan||!in_array('cms',$plan->features??[],true)||$members>$plan->editor_limit||$plan->website_limit<1)continue;
    $tier=LaunchCatalogue::managedTier($plan->code);
    if($tier!==null&&(!LaunchCatalogue::matchesHosting($tier,$quote['hosting']['name']??null,$quote['hosting']['storage_policy']??null)||!DB::table('hosting_packages')->where('id',$quote['hosting']['id'])->whereIn('name',[LaunchCatalogue::hostingName($tier),LaunchCatalogue::cloudHostingName($tier)])->where('active',true)->exists()))continue;
    $hosting=(int)($quote['hosting']['monthly_pence']??0)*($price->period==='annual'?12:1);
    $choices[]=['id'=>$price->id,'name'=>$plan->name,'period'=>$price->period,'total'=>(int)$price->amount_minor+$hosting];
   }
   return ['terms'=>$t,'cancel_at'=>$details['cancel_at']??null,'next_quote'=>$details['next_quote']??null,'choices'=>$choices];
  }catch(\Throwable){return [];}
 }
 public function action(CustomerAccount $customer,int $id,string $action,?int $priceId=null,?int $amount=null):void{
  abort_unless($this->enabled(),503);
  $o=$this->owned($customer->id,$id);$t=app(PackageRenewal::class)->terms($o,true,true);
  $details=json_decode($o->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
  abort_unless(now('UTC')->lt(CarbonImmutable::parse($t['start_at']??$t['start'],'UTC')),409,'Contact support after expiry.');
  abort_if(BillingOrder::where('organisation_id',$o->provisioned_organisation_id)->where('purpose','publisher_renewal')->whereIn('status',['pending','review'])->where('test_mode',false)->exists(),409,'Reconcile outstanding payment first.');
  if($action==='cancel'){
   $details['cancel_at']=$t['start'];unset($details['next_quote']);
   Licence::findOrFail($t['licence_id'])->update(['billing_grace_until'=>null]);
  }elseif($action==='resume'){
   abort_unless(isset($details['cancel_at']),409);unset($details['cancel_at']);
  }elseif($action==='clear_change'){unset($details['next_quote']);}
  elseif($action==='change'){
   abort_if(isset($details['cancel_at']),409,'Resume subscription before changing plan.');
   $current=$details['current_quote']??json_decode($o->package_quote,true,512,JSON_THROW_ON_ERROR);
   $candidate=PlanPrice::with('plan')->findOrFail((int)$priceId);
   $tier=LaunchCatalogue::managedTier($candidate->plan->code);
   if($tier!==null){
    abort_unless(LaunchCatalogue::matchesHosting($tier,$current['hosting']['name']??null,$current['hosting']['storage_policy']??null),409,'Managed hosting changes require reviewed setup.');
    $next=PublisherPackageQuote::build((int)$priceId,(int)$current['hosting']['id'],$candidate->period,true);
   }else $next=PublisherPackageQuote::build((int)$priceId,null,null,true);
   $hosting=(int)($current['hosting']['monthly_pence']??0)*($next['software_period']==='annual'?12:1);
   abort_unless($next['currency']==='GBP'&&in_array($next['software_period'],['monthly','annual'],true)&&$next['software_amount_minor']+$hosting===$amount&&$next['website_limit']>=1&&Website::findOrFail($t['site_id'])->members()->count()<=$next['editor_limit'],409,'Review the new price and editor limits.');
   $next['hosting']=$current['hosting'];if($next['hosting']){$next['hosting']['interval']=$next['software_period'];$next['hosting']['first_period_pence']=$hosting;}
   $next['package']=PublisherPackageQuote::name((bool)$current['hosting'],$next['included_ai_daily']!==null);
   $details['next_quote']=$next;
  }else abort(422);
  // Any changed consent requires a new mandate; never change its amount.
  HostingAutopay::invalidateService('package',$id);
  $this->save($o,$details);
  app(CustomerNotices::class)->queue($customer->id,'lifecycle:'.$id.':'.(string)\Illuminate\Support\Str::uuid(),'Subscription preference updated','Your subscription preference has changed. Existing paid service is preserved until its expiry. Review Cart & orders and reauthorise automatic payments if appropriate.');
  app(CustomerNotices::class)->operator($customer->id,'lifecycle:'.$id.':'.(string)\Illuminate\Support\Str::uuid(),'Subscription preference changed','Customer changed renewal preference for commercial order #'.$id.'.');
 }
 public function tick():int{
  if(!$this->enabled())return 0;
  $lock=Cache::lock('commercial:subscription-lifecycle',900);if(!$lock->get())return 0;
  try{
   $count=0;
   // Limit candidate set to licences approaching expiry; cursor streaming avoids loading all tenants.
   $ids=DB::table('commercial_orders as co')->join('licences as l','l.organisation_id','=','co.provisioned_organisation_id')->where('co.status','fulfilled')->whereNotNull('co.package_quote')->where('l.kind','subscription')->where('l.status','active')->where('l.ends_at','<=',now()->addDays(14))->select('co.id','co.customer_account_id')->orderBy('co.id')->lazyById(100,'co.id','id');
   foreach($ids as $candidate){
    try{DB::transaction(function()use($candidate){
     $o=$this->owned((int)$candidate->customer_account_id,(int)$candidate->id);
     $t=app(PackageRenewal::class)->terms($o,true,true);
     $d=json_decode($o->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
     $lic=Licence::findOrFail($t['licence_id']);if($lic->status!=='active')return;
     $date=CarbonImmutable::parse($t['start_at']??$t['start'],'UTC');$now=now('UTC');
     $cancel=isset($d['cancel_at']);$grace=$cancel?0:self::graceDays();
     $deadline=$date->addDays($grace);
     $lic->update(['billing_grace_until'=>$grace?$deadline:null]);
     $n=app(CustomerNotices::class);$customer=(int)$o->customer_account_id;$key=$o->id.':'.$t['start'];
     if(!$cancel){
      foreach(self::reminderDays() as $day){
       // Send only the reminder appropriate to today's window, not a backlog.
       if($now->toDateString()===$date->subDays($day)->toDateString())$n->queue($customer,'renewal-reminder:'.$key.':'.$day,'Publishing subscription renewal','Your next renewal date is '.$t['start'].' (UTC). Review your current renewal in the portal. Grace period: '.$grace.' days.');
      }
     }
     if($now->lt($deadline))return;
     // Never suspend while a submitted payment could still be successful.
     if(BillingOrder::where('organisation_id',$o->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->whereIn('status',['pending','review'])->exists()){
      $n->operator($customer,'renewal-overdue-review:'.$key,'Overdue renewal requires review','Outstanding payment must be reconciled before suspension. Order #'.$o->id.'.');return;
     }
     $lic->update(['status'=>'suspended','billing_grace_until'=>null]);
     $site=Website::findOrFail($t['site_id']);$site->update(['active'=>false]);
     HostingAutopay::invalidateService('package',(int)$o->id);
     $d['billing_suspended']=$t['start'];
     $d['billing_suspend_licence_updated_at']=$lic->fresh()->getRawOriginal('updated_at');
     $d['billing_suspend_site_updated_at']=$site->fresh()->getRawOriginal('updated_at');$this->save($o,$d);
     $n->queue($customer,'subscription-suspended:'.$key,'Publishing subscription ended',$cancel?'Your requested cancellation has taken effect. Content and payment records are preserved.':'Your subscription is overdue. Content is preserved; renew the eligible term in the portal or contact support.');
     $n->operator($customer,'subscription-suspended:'.$key,'Publishing subscription suspended','Commercial order #'.$o->id.' has ended. No data was deleted.');
    },3);$count++;}catch(\Throwable){Log::warning('Subscription lifecycle deferred',['commercial_order_id'=>$candidate->id]);}
   }
   return $count;
  }finally{$lock->release();}
 }
}
