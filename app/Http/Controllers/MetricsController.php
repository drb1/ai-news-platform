<?php
namespace App\Http\Controllers;
use App\Models\Advertisement;
class MetricsController{
 public function impression(Advertisement $advertisement){Advertisement::visible()->whereKey($advertisement->id)->toBase()->increment('impressions');return response()->noContent();}
 public function click(Advertisement $advertisement){$ad=Advertisement::visible()->findOrFail($advertisement->id);abort_unless(str_starts_with($ad->destination,'https://'),404);Advertisement::whereKey($ad->id)->toBase()->increment('clicks');return redirect()->away($ad->destination,302,['Cache-Control'=>'no-store']);}
}