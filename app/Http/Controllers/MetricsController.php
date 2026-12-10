<?php
namespace App\Http\Controllers;
use App\Models\Advertisement;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MetricsController{
 private function optedOut(Request $request):bool{return $request->header('Sec-GPC')==='1'||$request->header('DNT')==='1';}
 private function record(Request $request,Advertisement $advertisement,string $kind):void{
  if($this->optedOut($request))return;
  $site=app(CurrentSite::class)->id();$day=now('UTC')->toDateString();
  DB::transaction(function()use($advertisement,$site,$day,$kind){
   // Increment only a currently active campaign in the resolved tenant.
   if(!Advertisement::visible()->whereKey($advertisement->id)->toBase()->increment($kind))return;
   $key=['website_id'=>$site,'advertisement_id'=>$advertisement->id,'day'=>$day];
   DB::table('advertisement_daily_metrics')->insertOrIgnore($key+['impressions'=>0,'clicks'=>0]);
   DB::table('advertisement_daily_metrics')->where($key)->increment($kind);
  },3);
 }
 public function impression(Request $request,Advertisement $advertisement){$this->record($request,$advertisement,'impressions');return response()->noContent()->header('Cache-Control','no-store');}
 public function recordClick(Request $request,Advertisement $advertisement){$this->record($request,$advertisement,'clicks');return response()->noContent()->header('Cache-Control','no-store');}
 public function click(Request $request,Advertisement $advertisement){$ad=Advertisement::visible()->findOrFail($advertisement->id);abort_unless(str_starts_with($ad->destination,'https://'),404);
  // Legacy GET links remain navigable but must not count browser prefetches or bypass opt-outs.
  return redirect()->away($ad->destination,302,['Cache-Control'=>'no-store']);
 }
}
