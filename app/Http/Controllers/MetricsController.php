<?php
namespace App\Http\Controllers;
use App\Models\Advertisement;
use Illuminate\Http\Request;
class MetricsController{
 private function optedOut(Request $request):bool{return $request->header('Sec-GPC')==='1'||$request->header('DNT')==='1';}
 public function impression(Request $request,Advertisement $advertisement){if(!$this->optedOut($request))Advertisement::visible()->whereKey($advertisement->id)->toBase()->increment('impressions');return response()->noContent()->header('Cache-Control','no-store');}
 public function recordClick(Request $request,Advertisement $advertisement){if(!$this->optedOut($request))Advertisement::visible()->whereKey($advertisement->id)->toBase()->increment('clicks');return response()->noContent()->header('Cache-Control','no-store');}
 public function click(Request $request,Advertisement $advertisement){$ad=Advertisement::visible()->findOrFail($advertisement->id);abort_unless(str_starts_with($ad->destination,'https://'),404);if(!$this->optedOut($request))Advertisement::visible()->whereKey($ad->id)->toBase()->increment('clicks');return redirect()->away($ad->destination,302,['Cache-Control'=>'no-store']);}
}
