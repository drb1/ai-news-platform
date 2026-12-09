<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{Article,Advertisement,Category,ReaderAccount,ReaderComment};
use Illuminate\Http\Request;
final class PublisherAnalyticsController{
 public function index(Request $r,Access $access){
  $access->requireOwner();$days=(int)$r->input('days',30);abort_unless(in_array($days,[7,30,90,365],true),422);
  $q=Article::visible()->where('is_demo',false);$period=(clone $q)->where('published_at','>=',now()->subDays($days-1)->startOfDay());
  return response()->view('admin.analytics',['days'=>$days,'published'=>$period->count(),'allViews'=>(clone $q)->sum('views'),'periodArticleViews'=>(clone $period)->sum('views'),'top'=>(clone $q)->orderByDesc('views')->orderByDesc('id')->limit(20)->get(),'categoryTotals'=>(clone $period)->selectRaw('category_id,count(*) as stories')->groupBy('category_id')->pluck('stories','category_id'),'categories'=>Category::orderBy('name_en')->get()->keyBy('id'),'readers'=>ReaderAccount::count(),'comments'=>ReaderComment::where('status','approved')->count(),'campaigns'=>Advertisement::latest('id')->paginate(25)->withQueryString(),'contractTotals'=>Advertisement::whereNotNull('contract_currency')->whereNotNull('contract_minor')->selectRaw('contract_currency,sum(contract_minor) as amount')->groupBy('contract_currency')->pluck('amount','contract_currency')])->header('Cache-Control','private, no-store');
 }
 public function export(Access $access){
  $access->requireOwner();
  // Stream callback executes after tenant middleware unwinds: restore exact context.
  $site=app(\App\Tenancy\CurrentSite::class)->get();
  return response()->streamDownload(fn()=>app(\App\Tenancy\CurrentSite::class)->run($site,function(){
   $out=fopen('php://output','w');fputcsv($out,['Campaign','Advertiser','Placement','Impressions','Clicks','Contract currency','Contract amount minor','Reference'],',','"','');
   $safe=fn($s)=>preg_match('/^[\x00-\x20]*[=+@-]/u',(string)$s)?"'".$s:(string)$s;
   foreach(Advertisement::orderBy('id')->lazyById(100) as $a)fputcsv($out,[$safe($a->name),$safe($a->advertiser),$safe(implode('; ',$a->placementKeys())),$a->impressions,$a->clicks,$a->contract_currency,$a->contract_minor,$safe($a->contract_reference)],',','"','');
   fclose($out);
  }),'campaign-report.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
}
