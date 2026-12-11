<?php
namespace App\Hosting;
use App\Editorial\CentralMedia;
use Illuminate\Support\Facades\{DB,Log,Schema};
final class CdnPurgeQueue{
 public static function enqueue(int $site,?int $article=null):bool{
  $host=CentralMedia::host();if($site<1||$host===''||config('remote.mode'))return false;
  try{
   if(!Schema::hasTable('cdn_purges')||!\App\Models\CdnSetting::whereKey(1)->exists())return false;
   $prefix=$host.'/media/'.$site.'/'.($article&&$article>0?$article.'/':'');
   DB::table('cdn_purges')->upsert([['prefix'=>$prefix,'generation'=>bin2hex(random_bytes(16)),'attempts'=>0,'due_at'=>now(),'last_error'=>null,'created_at'=>now(),'updated_at'=>now()]],['prefix'],['generation','attempts','due_at','last_error','updated_at']);return true;
  }catch(\Throwable){Log::warning('CDN invalidation queue unavailable',['website_id'=>$site]);return false;}
 }
 public function process():int{
  $api=app(CloudflareCdn::class);$s=$api->settings();if(!$s)return 0;
  $rows=DB::table('cdn_purges')->where('due_at','<=',now())->orderBy('due_at')->limit(10)->get();
  if($rows->isEmpty())return 0;
  // Collapse only this captured batch. Generation-conditional acknowledgement
  // leaves any newly enqueued change pending, including children of a broad purge.
  $prefixes=$rows->pluck('prefix')->all();
  $prefixes=array_values(array_filter($prefixes,fn($p)=>!collect($prefixes)->contains(fn($parent)=>$parent!==$p&&str_starts_with($p,$parent))));
  try{$api->purge($s,$prefixes);}
  catch(\Throwable){foreach($rows as $row)DB::table('cdn_purges')->where('id',$row->id)->where('generation',$row->generation)->update(['attempts'=>$row->attempts+1,'due_at'=>now()->addSeconds(min(3600,60*2**min(6,$row->attempts))),'last_error'=>'Cloudflare purge failed; check token and zone permissions.','updated_at'=>now()]);return 0;}
  foreach($rows as $row)DB::table('cdn_purges')->where('id',$row->id)->where('generation',$row->generation)->delete();
  return $rows->count();
 }
}
