<?php
namespace App\Commercial;
use Illuminate\Support\Facades\{DB,Mail,Log,Cache};
use App\Models\CustomerAccount;
final class CustomerNotices{
 public function queue(int $customer,string $key,string $subject,string $body):void{
  DB::table('commercial_notifications')->insertOrIgnore(['customer_account_id'=>$customer,'event_key'=>$key,'subject'=>$subject,'body'=>$body,'state'=>'pending','next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function signup(CustomerAccount $account):void{
  $this->operator($account->id,'signup','New customer signup','Customer #'.$account->id.' has registered. Email verification may still be pending.');
 }
 /** Separate outbox keys for independent channel delivery, same existing table. */
 public function operator(int $customer,string $event,string $subject,string $body):void{
  if(filter_var(config('commercial.signup_alert_email'),FILTER_VALIDATE_EMAIL))$this->queue($customer,'operator:email:'.$customer.':'.$event,$subject,$body);
  if(app(TelegramAlerts::class)->enabled())$this->queue($customer,'operator:telegram:'.$customer.':'.$event,$subject,$body);
 }
 public function deliver():int{
  if(config('remote.mode')||!config('commercial.notifications_enabled'))return 0;
  $lock=Cache::lock('commercial:notice-delivery',900);if(!$lock->get())return 0;
  try{
   $count=0;$telegramSent=false;$telegramUsed=DB::table('commercial_notifications')->where('event_key','like','operator:telegram:%')->where('updated_at','>=',now()->startOfDay())->whereIn('state',['sending','sent','review'])->count();
   $pending=DB::table('commercial_notifications')->where('state','pending')->where('next_attempt_at','<=',now())->orderBy('id');
   $rows=CustomerSecurity::mailAvailable()?(clone $pending)->where('event_key','not like','operator:telegram:%')->limit(24)->get():collect();
   if(app(TelegramAlerts::class)->enabled())$rows=$rows->concat((clone $pending)->where('event_key','like','operator:telegram:%')->limit(1)->get());
   foreach($rows as $n){
    $operator=str_starts_with($n->event_key,'operator:');
    $telegram=str_starts_with($n->event_key,'operator:telegram:');
    $legacySms=str_starts_with($n->event_key,'operator:signup:sms:');
    if($legacySms){DB::table('commercial_notifications')->where('id',$n->id)->where('state','pending')->update(['state'=>'skipped','updated_at'=>now()]);continue;}
    if($telegram&&!app(TelegramAlerts::class)->enabled())continue;
    if(!$telegram&&!CustomerSecurity::mailAvailable())continue;
    if($telegram&&$telegramUsed>=max(0,min(500,(int)config('commercial.telegram_daily_limit')))){DB::table('commercial_notifications')->where('id',$n->id)->where('state','pending')->update(['next_attempt_at'=>now()->addDay()->startOfDay(),'updated_at'=>now()]);continue;}
    if($telegram&&$telegramSent)continue;
    $a=CustomerAccount::find($n->customer_account_id);if(!$a||(!$operator&&(!$a->active||!CustomerSecurity::verified($a)||$a->setup_hash!==null))){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'skipped','updated_at'=>now()]);continue;}
    // Reserve before external send. Unknown outcome remains in review rather than blind resend.
    if(DB::table('commercial_notifications')->where('id',$n->id)->where('state','pending')->update(['state'=>'sending','attempts'=>$n->attempts+1,'updated_at'=>now()])!==1)continue;
    try{if(str_starts_with($n->event_key,'owner-setup:')){
     $siteId=(int)substr($n->event_key,strlen('owner-setup:'));
     $site=\App\Models\Website::where('id',$siteId)->where('active',true)->whereNull('remote_server_id')->whereIn('organisation_id',app(CustomerAccess::class)->organisations($a->id))->first();
     $owner=$site?->members()->wherePivot('role','owner')->where('users.email',$a->email)->where('password_setup_pending',true)->first();
     if(!$site||!$site->organisation->licence?->isActive()||!$owner||!app(\App\Editorial\OwnerAccounts::class)->sendSetup($site,$owner))throw new \RuntimeException('Newsroom setup mail needs review.');
    }elseif($telegram){$telegramSent=true;$telegramUsed++;app(TelegramAlerts::class)->send($n->subject."\n".$n->body);}else{$to=$operator?config('commercial.signup_alert_email'):$a->email;if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Recipient unavailable.');Mail::raw($n->body.($operator?"\nCustomer email: ".$a->email."\nAdmin: ".route('platform.commercial.index'):"\nSign in to your customer portal for details."),fn($m)=>$m->to($to)->subject($n->subject));}DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'sent','sent_at'=>now(),'updated_at'=>now()]);$count++;}
    catch(\Throwable $e){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'review','updated_at'=>now()]);Log::warning('Commercial notice needs review',['notice_id'=>$n->id]);}
   }
   return $count;
  }finally{$lock->release();}
 }
}
