<?php
namespace App\Hosting;
use Illuminate\Support\Facades\{Cache,DB,Mail,Log};
final class AlertDelivery{
 public function deliver():int{
  if(config('remote.mode')||!config('hosting.alerts_enabled'))return 0;
  $email=(string)config('hosting.alert_email');if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Configure a valid alert recipient.');
  $lock=Cache::lock('hosting:alert-delivery',300);if(!$lock->get())return 0;
  try{
   $rows=DB::table('hosting_alerts')->whereNull('resolved_at')->whereNull('notified_at')->orderBy('first_seen_at')->limit(50)->get();
   if($rows->isEmpty())return 0;
   $body=$rows->map(fn($a)=>strtoupper($a->severity).' | '.$a->scope.' | '.$a->message.' | '.$a->first_seen_at)->implode("\n");
   try{Mail::raw("Open infrastructure alerts:\n\n".$body,function($m)use($email){$m->to($email)->subject('News platform hosting alerts');});}
   catch(\Throwable $e){Log::warning('Hosting alert delivery failed',['exception'=>get_class($e)]);return 0;}
   foreach($rows as $a)DB::table('hosting_alerts')->where('id',$a->id)->where('first_seen_at',$a->first_seen_at)->whereNull('resolved_at')->whereNull('notified_at')->update(['notified_at'=>now()]);
   return $rows->count();
  }finally{$lock->release();}
 }
}
