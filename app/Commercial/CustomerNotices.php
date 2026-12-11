<?php
namespace App\Commercial;
use Illuminate\Support\Facades\{DB,Mail,Log,Cache,Http};
use App\Models\CustomerAccount;
final class CustomerNotices{
 public function queue(int $customer,string $key,string $subject,string $body):void{
  DB::table('commercial_notifications')->insertOrIgnore(['customer_account_id'=>$customer,'event_key'=>$key,'subject'=>$subject,'body'=>$body,'state'=>'pending','next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function signup(CustomerAccount $account):void{
  if(filter_var(config('commercial.signup_alert_email'),FILTER_VALIDATE_EMAIL))$this->queue($account->id,'operator:signup:email:'.$account->id,'New customer signup','Customer #'.$account->id.' has registered. Email verification may still be pending.');
  if(config('commercial.signup_sms_enabled'))$this->queue($account->id,'operator:signup:sms:'.$account->id,'New customer signup','New publishing customer #'.$account->id.'. Sign in to the platform admin for details.');
 }
 private function sms(string $body):void{
  $sid=(string)config('commercial.twilio_sid');$token=(string)config('commercial.twilio_token');$from=(string)config('commercial.twilio_from');$to=(string)config('commercial.signup_sms_to');
  if(!preg_match('/^AC[a-fA-F0-9]{32}$/D',$sid)||$token===''||!preg_match('/^\+[1-9][0-9]{7,14}$/D',$from)||!preg_match('/^\+[1-9][0-9]{7,14}$/D',$to))throw new \RuntimeException('SMS not configured.');
  $response=Http::withBasicAuth($sid,$token)->asForm()->withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(15)->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json',['From'=>$from,'To'=>$to,'Body'=>$body])->throw()->json();
  if(!is_array($response)||!preg_match('/^SM[a-fA-F0-9]{32}$/D',(string)($response['sid']??''))||!in_array($response['status']??null,['accepted','queued','sending','sent','delivered'],true))throw new \RuntimeException('SMS acceptance not confirmed.');
 }
 public function deliver():int{
  if(config('remote.mode')||!config('commercial.notifications_enabled')||!CustomerSecurity::mailAvailable())return 0;
  $lock=Cache::lock('commercial:notice-delivery',900);if(!$lock->get())return 0;
  try{
   $count=0;$smsUsed=DB::table('commercial_notifications')->where('event_key','like','operator:signup:sms:%')->where('updated_at','>=',now()->startOfDay())->whereIn('state',['sending','sent','review'])->count();
   foreach(DB::table('commercial_notifications')->where('state','pending')->where('next_attempt_at','<=',now())->orderBy('id')->limit(25)->get() as $n){
    $operator=str_starts_with($n->event_key,'operator:signup:email:')||str_starts_with($n->event_key,'operator:signup:sms:');$sms=str_starts_with($n->event_key,'operator:signup:sms:');
    if($sms&&(!config('commercial.signup_sms_enabled')||$smsUsed>=max(0,min(100,(int)config('commercial.signup_sms_daily_limit'))))){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'skipped','updated_at'=>now()]);continue;}
    $a=CustomerAccount::find($n->customer_account_id);if(!$a||!$a->active||(!$operator&&(!CustomerSecurity::verified($a)||$a->setup_hash!==null))){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'skipped','updated_at'=>now()]);continue;}
    // Reserve before external send. Unknown outcome remains in review rather than blind resend.
    if(DB::table('commercial_notifications')->where('id',$n->id)->where('state','pending')->update(['state'=>'sending','attempts'=>$n->attempts+1,'updated_at'=>now()])!==1)continue;
    try{if(str_starts_with($n->event_key,'owner-setup:')){
     $siteId=(int)substr($n->event_key,strlen('owner-setup:'));
     $site=\App\Models\Website::where('id',$siteId)->where('active',true)->whereNull('remote_server_id')->whereIn('organisation_id',app(CustomerAccess::class)->organisations($a->id))->first();
     $owner=$site?->members()->wherePivot('role','owner')->where('users.email',$a->email)->where('password_setup_pending',true)->first();
     if(!$site||!$site->organisation->licence?->isActive()||!$owner||!app(\App\Editorial\OwnerAccounts::class)->sendSetup($site,$owner))throw new \RuntimeException('Newsroom setup mail needs review.');
    }elseif($sms){$smsUsed++;$this->sms($n->body);}else{$to=$operator?config('commercial.signup_alert_email'):$a->email;if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Recipient unavailable.');Mail::raw($n->body.($operator?"\nCustomer email: ".$a->email."\nAdmin: ".route('platform.commercial.index'):"\nSign in to your customer portal for details."),fn($m)=>$m->to($to)->subject($n->subject));}DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'sent','sent_at'=>now(),'updated_at'=>now()]);$count++;}
    catch(\Throwable $e){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'review','updated_at'=>now()]);Log::warning('Commercial notice needs review',['notice_id'=>$n->id]);}
   }
   return $count;
  }finally{$lock->release();}
 }
}
