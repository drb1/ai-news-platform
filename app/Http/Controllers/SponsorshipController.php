<?php
namespace App\Http\Controllers;

use App\Editorial\{Access,AdOptimisation,CentralMedia,CommercialMedia,MediaObjects,PublicAdvertisements,PublicFeed};
use App\Models\{Advertisement,Article,Website};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,URL};

final class SponsorshipController{
 public function diagnostics(Access $access){
  $access->requirePermission('ads.manage');$site=app(CurrentSite::class)->get();
  $slots=app(PublicAdvertisements::class)->enabledSlots(app(Design::class)->current());
  $ads=Advertisement::with('media')->latest('id')->paginate(25);
  $states=[];
  foreach($ads as $ad){
   $states[$ad->id]=['published_slots'=>array_values(array_intersect($ad->placementKeys(),$slots)),'creative'=>AdOptimisation::status($ad->media),'owned'=>$ad->media&&MediaObjects::owned($ad->media->path)];
  }
  return response()->view('admin.sponsorship-diagnostics',compact('site','ads','states'))->header('Cache-Control','private, no-store');
 }
 public function settings(Request $r,Access $access){
  $access->requireOwner();$r->validate(['commercial_cdn_enabled'=>'required|boolean','support_message_enabled'=>'required|boolean']);
  $site=app(CurrentSite::class)->get();
  DB::transaction(function()use($site,$r){
   $s=Website::lockForUpdate()->findOrFail($site->id);
   if($r->boolean('commercial_cdn_enabled')&&!CentralMedia::enabled($s))throw \Illuminate\Validation\ValidationException::withMessages(['commercial_cdn_enabled'=>'Activate the central image CDN for this publisher first.']);
   $s->update(['publisher_profile'=>array_replace($s->publisher_profile??[],['commercial_cdn_enabled'=>$r->boolean('commercial_cdn_enabled'),'support_message_enabled'=>$r->boolean('support_message_enabled')])]);
  },3);
  PublicFeed::invalidate($site->id);
  return back()->with('notice','Sponsorship settings saved. Previously cached CDN creatives may remain available for up to the configured edge TTL.');
 }
 public function articles(Request $r,Access $access){
  $access->requirePermission('ads.manage');$d=$r->validate(['q'=>'nullable|string|max:100','sponsored'=>'nullable|boolean']);
  $q=trim($d['q']??'');$only=$r->boolean('sponsored');
  $articles=Article::where('is_demo',false)->newsOnly()->when($only,fn($b)=>$b->whereNotNull('sponsor_name'))->when($q!=='',fn($b)=>$b->where(fn($c)=>$c->where('title','like','%'.$q.'%')->orWhere('sponsor_name','like','%'.$q.'%')))->latest('id')->paginate(25,['id','title','slug','status','sponsor_name','sponsor_url'])->withQueryString();
  return response()->view('admin.sponsored-articles',compact('articles','q','only'))->header('Cache-Control','private, no-store');
 }
 public function saveArticle(Request $r,Access $access,Article $article){
  $access->requirePermission('ads.manage');$d=$r->validate(['sponsor_name'=>'nullable|string|max:200','sponsor_url'=>'nullable|url:https|max:2048']);
  abort_if($article->is_demo||$article->isShortFormat(),422);
  $name=trim((string)($d['sponsor_name']??''));
  $article->forceFill(['sponsor_name'=>$name!==''?$name:null,'sponsor_url'=>$name!==''?($d['sponsor_url']??null):null])->save();
  PublicFeed::invalidate(app(CurrentSite::class)->id());
  return back()->with('notice','Article sponsorship disclosure saved. Publication status has not changed.');
 }
 private function rows(Advertisement $ad){
  return DB::table('advertisement_daily_metrics')->where('website_id',app(CurrentSite::class)->id())->where('advertisement_id',$ad->id)->where('day','>=',now('UTC')->subDays(29)->toDateString())->orderByDesc('day')->get(['day','impressions','clicks']);
 }
 public function report(Access $access,Advertisement $ad){
  $access->requirePermission('ads.manage');return response()->view('admin.advertiser-report',['ad'=>$ad,'rows'=>$this->rows($ad),'shared'=>false])->header('Cache-Control','private, no-store');
 }
 public function share(Request $r,Access $access,Advertisement $ad){
  $access->requirePermission('ads.manage');$r->validate(['revoke'=>'nullable|boolean']);
  if($r->boolean('revoke')){$ad->forceFill(['report_share_hash'=>null])->save();return back()->with('notice','Advertiser report link revoked.');}
  $token=bin2hex(random_bytes(32));$ad->forceFill(['report_share_hash'=>hash('sha256',$token)])->save();
  $url=URL::temporarySignedRoute('sponsorship.report.shared',now()->addDays(7),['advertisement'=>$ad->id,'token'=>$token]);
  return back()->with('report_link',$url)->with('notice','New read-only link created. Previous links are invalid.');
 }
 public function shared(Request $r,Advertisement $advertisement,string $token){
  abort_unless($r->hasValidSignature()&&preg_match('/^[a-f0-9]{64}$/D',$token)&&is_string($advertisement->report_share_hash)&&hash_equals($advertisement->report_share_hash,hash('sha256',$token)),404);
  return response()->view('admin.advertiser-report',['ad'=>$advertisement,'rows'=>$this->rows($advertisement),'shared'=>true])->withHeaders(['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer','X-Robots-Tag'=>'noindex, nofollow','X-Frame-Options'=>'DENY']);
 }
 public function csv(Access $access,Advertisement $ad){
  $access->requirePermission('ads.manage');$rows=$this->rows($ad);
  return response()->streamDownload(function()use($rows){$out=fopen('php://output','w');fputcsv($out,['Date (UTC)','Measured impressions','Measured clicks'],',','"','');foreach($rows as $row)fputcsv($out,[$row->day,$row->impressions,$row->clicks],',','"','');fclose($out);},'campaign-'.$ad->id.'-30-day-report.csv',['Cache-Control'=>'private, no-store','Content-Type'=>'text/csv; charset=UTF-8']);
 }
}
