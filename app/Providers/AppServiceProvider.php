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
  RateLimiter::for('reader-comments',fn(Request $r)=>Limit::perMinute(12)->by($key($r))->response($response));
  RateLimiter::for('reader-reactions',fn(Request $r)=>Limit::perMinute(60)->by($key($r))->response($response));
 }
}
