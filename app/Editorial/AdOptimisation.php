<?php
namespace App\Editorial;

use App\Models\{MediaAsset,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Storage};

/** Disposable local job state, keyed by immutable creative revision. No encoding on HTTP requests. */
final class AdOptimisation{
 private const MAX_ATTEMPTS=4;
 private const RECOVER_AFTER=900;
 private static function folder(MediaAsset $asset):string{
  abort_unless((int)$asset->website_id===app(CurrentSite::class)->id()&&MediaObjects::owned($asset->path),404);
  return 'sites/'.$asset->website_id.'/ad-derivatives/jobs/'.hash('sha256',json_encode([$asset->id,$asset->path,(string)$asset->updated_at],JSON_THROW_ON_ERROR));
 }
 private static function read(string $folder):array{
  try{$disk=Storage::disk('local');if(!$disk->exists($folder.'/status.json'))return [];return json_decode($disk->get($folder.'/status.json'),true,8,JSON_THROW_ON_ERROR)?:[];}catch(\Throwable){return [];}
 }
 private static function write(string $folder,array $state):void{
  $disk=Storage::disk('local');$path=$disk->path($folder);$tmp=$path.'/'.bin2hex(random_bytes(8)).'.tmp';
  try{if(file_put_contents($tmp,json_encode($state+['updated_at'=>now()->timestamp],JSON_THROW_ON_ERROR))===false||!rename($tmp,$path.'/status.json'))throw new \RuntimeException('Cannot save creative optimisation status.');}
  finally{if(is_file($tmp))unlink($tmp);}
 }
 private static function lock(string $folder,callable $work):mixed{
  $disk=Storage::disk('local');$disk->makeDirectory($folder);
  $lock=fopen($disk->path($folder.'/.job-lock'),'c');if(!$lock)throw new \RuntimeException('Cannot lock creative job.');
  try{if(!flock($lock,LOCK_EX|LOCK_NB))return 'busy';return $work();}finally{fclose($lock);}
 }
 public static function status(?MediaAsset $asset):array{
  $empty=['status'=>'Unavailable','attempts'=>0,'original_bytes'=>null,'variants'=>[],'retry'=>false];
  if(!$asset||!MediaObjects::owned($asset->path)||(int)$asset->website_id!==app(CurrentSite::class)->id())return $empty;
  if($asset->videoMime())return array_replace($empty,['status'=>'Video original']);
  $state=self::read(self::folder($asset));$meta=AdImageDelivery::manifest($asset);
  $bytes=$meta['original_bytes']??null;$variants=[];
  try{$disk=Storage::disk('local');if(!$bytes&&!MediaObjects::remote($asset->path)&&$disk->exists($asset->path))$bytes=$disk->size($asset->path);
   foreach($meta['variants']??[] as $width=>$actual)$variants[]=['width'=>$actual,'bytes'=>$disk->size($meta['directory'].'/'.$width.'.webp')];
  }catch(\Throwable){}
  $phase=$state['status']??'pending';
  if($variants)$phase='optimised';
  elseif($meta!==null&&empty($state['force']))$phase='original retained';
  elseif($phase==='original retained'&&$meta===null)$phase='pending';
  if($phase==='running'&&($state['updated_at']??0)<now()->timestamp-self::RECOVER_AFTER)$phase='pending';
  if($phase==='optimised'&&!$variants)$phase='pending';
  return ['status'=>ucfirst($phase),'attempts'=>(int)($state['attempts']??0),'original_bytes'=>$bytes,'variants'=>$variants,'retry'=>in_array($phase,['failed','original retained','retry waiting'],true)];
 }
 public static function retry(MediaAsset $asset):string{
  if($asset->videoMime())return 'video';
  $folder=self::folder($asset);
  return self::lock($folder,function()use($folder,$asset){
   if(AdImageDelivery::manifest($asset)['variants']??[])return 'existing';
   self::write($folder,['status'=>'pending','attempts'=>0,'next_at'=>0,'force'=>true]);return 'queued';
  });
 }
 public static function process(MediaAsset $asset):string{
  if($asset->videoMime()||!MediaObjects::owned($asset->path))return 'skipped';
  $folder=self::folder($asset);$state=self::read($folder);$meta=AdImageDelivery::manifest($asset);
  if($meta['variants']??[])return 'skipped';
  if(($state['next_at']??0)>now()->timestamp||($state['status']??'')==='failed')return 'skipped';
  if(($state['status']??'')==='running'&&($state['updated_at']??0)>now()->timestamp-self::RECOVER_AFTER)return 'skipped';
  if($meta!==null&&empty($state['force']))return 'skipped'; // a successful no-savings manifest is terminal
  return self::lock($folder,function()use($asset,$folder){
   $state=self::read($folder);$meta=AdImageDelivery::manifest($asset);
   if(($meta['variants']??[])||($meta!==null&&empty($state['force']))||($state['next_at']??0)>now()->timestamp||($state['status']??'')==='failed')return 'skipped';
   $attempts=in_array($state['status']??'',['optimised','original retained'],true)?1:(int)($state['attempts']??0)+1;
   if($attempts>self::MAX_ATTEMPTS){self::write($folder,['status'=>'failed','attempts'=>self::MAX_ATTEMPTS]);return 'failed';}
   self::write($folder,['status'=>'running','attempts'=>$attempts,'force'=>(bool)($state['force']??false)]);
   try{
    $result=AdImageDelivery::prepare($asset,(bool)($state['force']??false));
    if($result==='busy'){self::write($folder,['status'=>'pending','attempts'=>$attempts-1,'next_at'=>now()->addMinute()->timestamp,'force'=>(bool)($state['force']??false)]);return 'busy';}
    if(in_array($result,['prepared','existing','original retained'],true)){self::write($folder,['status'=>$result==='original retained'?'original retained':'optimised','attempts'=>$attempts]);return $result;}
    throw new \RuntimeException('Original missing.');
   }catch(\Throwable $e){
    self::write($folder,['status'=>$attempts>=self::MAX_ATTEMPTS?'failed':'retry waiting','attempts'=>$attempts,'next_at'=>now()->addMinutes(5*(4**($attempts-1)))->timestamp,'force'=>(bool)($state['force']??false)]);
    \Illuminate\Support\Facades\Log::warning('Ad optimisation failed; original retained',['site_id'=>$asset->website_id,'asset_id'=>$asset->id,'attempt'=>$attempts,'error'=>get_class($e)]);
    return 'failed';
   }
  });
 }
 /** At most one expensive conversion per invocation by default, including paused/scheduled campaigns. */
 public function run(int $limit=1):array{
  $limit=max(1,min(3,$limit));$processed=0;$failed=0;
  $query=DB::table('media_assets')->join('websites','websites.id','=','media_assets.website_id')->where('websites.active',true)->whereNull('websites.remote_server_id')
   ->whereRaw('LOWER(media_assets.path) NOT LIKE ?', ['%.mp4'])->whereRaw('LOWER(media_assets.path) NOT LIKE ?', ['%.webm'])
   ->whereExists(fn($q)=>$q->selectRaw('1')->from('advertisements')->whereColumn('advertisements.media_asset_id','media_assets.id')->whereColumn('advertisements.website_id','media_assets.website_id'))
   ->select('media_assets.id','media_assets.website_id');
  $sites=[];
  foreach($query->lazyById(50,'media_assets.id','id') as $row){
   $site=$sites[$row->website_id]??=Website::whereKey($row->website_id)->where('active',true)->whereNull('remote_server_id')->first();
   if(!$site)continue;
   try{$result=app(CurrentSite::class)->run($site,function()use($row){$asset=MediaAsset::find($row->id);return $asset?self::process($asset):'skipped';});}
   catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Ad optimisation state unavailable',['site_id'=>$row->website_id,'asset_id'=>$row->id,'error'=>get_class($e)]);$result='failed';}
   if($result==='skipped')continue;
   $processed++;if($result==='failed')$failed++;if($processed>=$limit)break;
  }
  return compact('processed','failed');
 }
}
