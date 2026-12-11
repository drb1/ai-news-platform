<?php
namespace App\Providers;
use App\Tenancy\CurrentSite;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider {
 public function register():void{$this->app->scoped(CurrentSite::class,fn()=>new CurrentSite);}
 public function boot():void{
  foreach([\App\Models\Article::class,\App\Models\AiOutput::class,\App\Models\Category::class] as $model){
   foreach(['saved','deleted'] as $event)$model::$event(function($row){$id=(int)$row->website_id;if($id>0)\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Editorial\PublicFeed::invalidate($id));});
  }
  // CDN invalidations are committed asynchronously and never make a network call in an editorial request.
  $queue=static function($row,?int $article=null):void{
   $site=(int)$row->website_id;
   if($site>0)\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Hosting\CdnPurgeQueue::enqueue($site,$article));
  };
  \App\Models\Article::updated(function($row)use($queue){if($row->wasChanged(['image_path','inline_media','retained_translation','status','published_at','source_language','revision']))$queue($row,(int)$row->id);});
  \App\Models\Article::deleted(fn($row)=>$queue($row,(int)$row->id));
  \App\Models\AiOutput::saved(function($row)use($queue){if(in_array($row->kind,['translation','summary'],true)&&($row->wasChanged(['approved_at','payload','source_hash'])||$row->wasRecentlyCreated))$queue($row,(int)$row->article_id);});
  \App\Models\AiOutput::deleted(function($row)use($queue){if(in_array($row->kind,['translation','summary'],true))$queue($row,(int)$row->article_id);});
  \App\Models\WebsiteDesign::updated(function($row)use($queue){if($row->wasChanged('published'))$queue($row);});
  \App\Models\WebsiteDesign::created(fn($row)=>$queue($row));
  \App\Models\MediaAsset::updated(function($row)use($queue){if($row->wasChanged('path'))$queue($row);});
  \App\Models\MediaAsset::deleted(fn($row)=>$queue($row));
  \App\Models\Advertisement::updated(function($row)use($queue){if($row->wasChanged(['media_asset_id','placement','additional_placements','starts_at','ends_at','active']))$queue($row);});
  \App\Models\Advertisement::deleted(fn($row)=>$queue($row));
  \App\Models\Website::updated(function($row){$id=(int)$row->id;if($row->wasChanged(['active','name','domain','publisher_profile','search_indexing']))\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Hosting\CdnPurgeQueue::enqueue($id));});
  \App\Models\Website::deleted(function($row){$id=(int)$row->id;\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Hosting\CdnPurgeQueue::enqueue($id));});
  \App\Models\Website::created(function($row){$id=(int)$row->id;\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Hosting\CdnOperations::enqueueDns($id));});
  \App\Models\Website::updated(function($row){if($row->wasChanged('domain')){$id=(int)$row->id;\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Hosting\CdnOperations::enqueueDns($id));}});
  // Only changes affecting dashboard membership/counts invalidate this cache.
  $invalidateCounts=static function($row):void{
   $id=(int)$row->website_id;
   if($id>0)\Illuminate\Support\Facades\DB::afterCommit(fn()=>\App\Editorial\NewsroomCounters::invalidate($id));
  };
  \App\Models\Article::created($invalidateCounts);
  \App\Models\Article::deleted($invalidateCounts);
  \App\Models\Article::updated(function($row)use($invalidateCounts){
   if($row->wasChanged(['status','user_id','category_id','is_short','demo_media_type','youtube_id']))$invalidateCounts($row);
  });
  \App\Models\Category::created($invalidateCounts);
  \App\Models\Category::deleted($invalidateCounts);
  \App\Models\Category::updated(function($row)use($invalidateCounts){if($row->wasChanged('slug'))$invalidateCounts($row);});
  $key=static function(Request $r):string{
   $site=app(CurrentSite::class)->id();
   $reader=auth('reader')->user();
   return $site.':'.($reader&&(int)$reader->website_id===$site?'reader:'.$reader->id:'guest:'.$r->ip());
  };
  $response=static function(Request $r,array $headers){
   $seconds=max(1,(int)($headers['Retry-After']??60));
   $message=$r->input('edition')==='en'?'Too many requests. Please try again in '.$seconds.' seconds.':'धेरै अनुरोध भए। कृपया '.$seconds.' सेकेन्डपछि फेरि प्रयास गर्नुहोस्।';
   if($r->expectsJson())return response()->json(['message'=>$message,'retry_after'=>$seconds],429,$headers);
   $input=array_filter($r->only(['body','parent_id','edition']),fn($v)=>is_string($v)||is_int($v));
   if(isset($input['body']))$input['body']=mb_substr((string)$input['body'],0,1500);
   return redirect()->back()->withInput($input)->with('reader_rate_notice',$message)->withHeaders($headers);
  };
  // Isolate migration actions from generic authenticated CMS counters and from other tenants.
  $transferKey=static fn(Request $r):string=>app(CurrentSite::class)->id().':owner:'.$r->user()->id;
  $transferResponse=static function(Request $r,array $headers){
   $seconds=max(1,(int)($headers['Retry-After']??60));
   $message='Too many migration requests. Please try again in '.$seconds.' seconds. Your transfer and progress are unchanged.';
   if($r->expectsJson()||$r->routeIs('publisher.wordpress.transferProgress'))return response()->json(['message'=>$message,'retry_after'=>$seconds],429,$headers);
   $transfer=$r->route('transfer');
   $target=$transfer?redirect()->route('publisher.wordpress.transferShow',$transfer):redirect()->route('publisher.wordpress.transfer');
   return $target->with('notice',$message)->withHeaders($headers);
  };
  foreach(['create'=>10,'rotate'=>5,'approve'=>10,'revoke'=>10,'release'=>10,'progress'=>30] as $action=>$max){
   RateLimiter::for('wordpress-transfer-'.$action,fn(Request $r)=>Limit::perMinute($max)->by($transferKey($r))->response($transferResponse));
  }
  RateLimiter::for('reader-comments',fn(Request $r)=>Limit::perMinute(12)->by($key($r))->response($response));
  RateLimiter::for('reader-reactions',fn(Request $r)=>Limit::perMinute(60)->by($key($r))->response($response));
 }
}
