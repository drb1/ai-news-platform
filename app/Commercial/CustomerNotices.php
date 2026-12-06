<?php
namespace App\Commercial;
use Illuminate\Support\Facades\{DB,Mail,Log,Cache};
use App\Models\CustomerAccount;
final class CustomerNotices{
 public function queue(int $customer,string $key,string $subject,string $body):void{
  DB::table('commercial_notifications')->insertOrIgnore(['customer_account_id'=>$customer,'event_key'=>$key,'subject'=>$subject,'body'=>$body,'state'=>'pending','next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function deliver():int{
  if(config('remote.mode')||!config('commercial.notifications_enabled')||!CustomerSecurity::mailAvailable())return 0;
  $lock=Cache::lock('commercial:notice-delivery',300);if(!$lock->get())return 0;
  try{
   $count=0;
   foreach(DB::table('commercial_notifications')->where('state','pending')->where('next_attempt_at','<=',now())->orderBy('id')->limit(25)->get() as $n){
    $a=CustomerAccount::find($n->customer_account_id);if(!$a||!$a->active||!CustomerSecurity::verified($a)||$a->setup_hash!==null){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'skipped','updated_at'=>now()]);continue;}
    // Reserve before external send. Unknown outcome remains in review rather than blind resend.
    if(DB::table('commercial_notifications')->where('id',$n->id)->where('state','pending')->update(['state'=>'sending','attempts'=>$n->attempts+1,'updated_at'=>now()])!==1)continue;
    try{Mail::raw($n->body."\nSign in to your customer portal for details.",fn($m)=>$m->to($a->email)->subject($n->subject));DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'sent','sent_at'=>now(),'updated_at'=>now()]);$count++;}
    catch(\Throwable $e){DB::table('commercial_notifications')->where('id',$n->id)->update(['state'=>'review','updated_at'=>now()]);Log::warning('Commercial notice needs review',['notice_id'=>$n->id]);}
   }
   return $count;
  }finally{$lock->release();}
 }
}
