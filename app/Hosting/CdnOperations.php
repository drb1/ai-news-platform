<?php
namespace App\Hosting;
use App\Editorial\CentralMedia;
use App\Models\Website;
use App\Tenancy\PlatformDomains;
use Illuminate\Support\Facades\{DB,Http,Log,Schema};

final class CdnOperations{
 public static function enqueueDns(int $website):void{
  if(config('remote.mode'))return;
  try{
   if(!Schema::hasTable('cdn_dns_jobs')||!(app(CloudflareCdn::class)->settings()?->auto_dns))return;
   $site=Website::find($website);
   if(!$site||$site->remote_server_id!==null||!PlatformDomains::managed($site->domain))return;
   DB::table('cdn_dns_jobs')->upsert([['website_id'=>$website,'domain'=>$site->domain,'generation'=>bin2hex(random_bytes(16)),'attempts'=>0,'due_at'=>now(),'last_error'=>null,'created_at'=>now(),'updated_at'=>now()]],['website_id'],['domain','generation','attempts','due_at','last_error','updated_at']);
  }catch(\Throwable){Log::warning('CDN DNS queue unavailable',['website_id'=>$website]);}
 }
 public function processDns():int{
  $api=app(CloudflareCdn::class);$s=$api->settings();if(!($s?->auto_dns))return 0;
  $rows=DB::table('cdn_dns_jobs')->where('due_at','<=',now())->orderBy('due_at')->limit(5)->get();$done=0;
  foreach($rows as $row){
   $q=DB::table('cdn_dns_jobs')->where('website_id',$row->website_id)->where('generation',$row->generation);
   $site=Website::find($row->website_id);
   if(!$site||$site->domain!==$row->domain||$site->remote_server_id!==null||!PlatformDomains::managed($site->domain)){$q->delete();continue;}
   try{$api->ensureDns($s,$site);$q->delete();$done++;}
   catch(\Throwable){$q->update(['attempts'=>$row->attempts+1,'last_error'=>'DNS provisioning failed; verify permissions, origin and record conflicts.','due_at'=>now()->addSeconds(min(3600,60*2**min(6,$row->attempts))),'updated_at'=>now()]);}
  }
  return $done;
 }
 public function health():?bool{
  $s=app(CloudflareCdn::class)->settings();$host=CentralMedia::host();
  if(!$s||!$host||!str_ends_with($host,'.'.$s->zone_name))return null;
  try{$r=Http::connectTimeout(3)->timeout(5)->withoutRedirecting()->get('https://'.$host.'/robots.txt');$ok=$r->ok()&&str_contains($r->body(),'User-agent:');}catch(\Throwable){$ok=false;}
  DB::table('cdn_settings')->where('id',$s->id)->where('zone_id',$s->zone_id)->update(['health_status'=>$ok?'reachable':'unreachable','health_checked_at'=>now()]);
  if(!$ok&&$s->health_status!=='unreachable')Log::warning('Central media HTTPS health check failed');
  return $ok;
 }
}
