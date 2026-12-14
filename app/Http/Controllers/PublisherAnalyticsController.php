<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{Article,Advertisement,Category,ReaderAccount,ReaderComment};
use Illuminate\Http\Request;
final class PublisherAnalyticsController{
 public function index(Request $r,Access $access){
  $access->requirePermission('analytics.view');
  $filters=$r->validate(['days'=>'nullable|integer|in:7,30,90,365','campaign'=>'nullable|string|max:100','campaign_status'=>'nullable|in:running,paused,scheduled,expired']);
  $days=(int)($filters['days']??30);$campaign=trim($filters['campaign']??'');$campaignStatus=$filters['campaign_status']??'';
  $now=now();$since=$now->copy()->subDays($days-1)->startOfDay();
  $q=Article::visible()->where('is_demo',false);$period=(clone $q)->where('published_at','>=',$since);
  $totals=(clone $q)->toBase()->selectRaw('COUNT(*) AS all_published, COUNT(CASE WHEN published_at >= ? THEN 1 END) AS published, COALESCE(SUM(views),0) AS all_views, COALESCE(SUM(CASE WHEN published_at >= ? THEN views ELSE 0 END),0) AS period_views',[$since,$since])->first();
  // Publication dates, not historical page views. DATE() is supported by SQLite and PostgreSQL.
  $daily=(clone $period)->toBase()->selectRaw('DATE(published_at) AS publication_day, COUNT(*) AS total')->groupByRaw('DATE(published_at)')->pluck('total','publication_day');
  $step=$days>30?7:1;$timeline=[];
  for($offset=0;$offset<$days;$offset+=$step){
   $from=$since->copy()->addDays($offset);$to=$since->copy()->addDays(min($days-1,$offset+$step-1));$count=0;
   for($i=$offset;$i<=min($days-1,$offset+$step-1);$i++)$count+=(int)($daily[$since->copy()->addDays($i)->toDateString()]??0);
   $timeline[]=['label'=>$from->format('d M').($from->isSameDay($to)?'':' – '.$to->format('d M')),'count'=>$count];
  }
  $ads=Advertisement::query();$adTotals=(clone $ads)->toBase()->selectRaw('COUNT(*) AS total, COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(clicks),0) AS clicks')->first();
  $campaigns=(clone $ads)->filterCampaignStatus($campaignStatus)->when($campaign!=='',fn($b)=>$b->where(fn($c)=>$c->where('name','like','%'.$campaign.'%')->orWhere('advertiser','like','%'.$campaign.'%')))->latest('id')->paginate(25)->withQueryString();
  return response()->view('admin.analytics',[
   'days'=>$days,'since'=>$since,'until'=>$now,'timeline'=>$timeline,'bucketDays'=>$step,'published'=>(int)$totals->published,'allPublished'=>(int)$totals->all_published,'allViews'=>(int)$totals->all_views,'periodArticleViews'=>(int)$totals->period_views,
   'top'=>(clone $q)->orderByDesc('views')->orderByDesc('id')->limit(20)->get(['id','title','views','published_at']),
   'categoryTotals'=>(clone $period)->selectRaw('category_id,count(*) as stories')->groupBy('category_id')->orderByDesc('stories')->orderBy('category_id')->pluck('stories','category_id'),
   'categories'=>Category::orderBy('name_en')->get(['id','name_en'])->keyBy('id'),'readers'=>ReaderAccount::count(),'comments'=>ReaderComment::where('status','approved')->count(),
   'recentAdMetrics'=>\Illuminate\Support\Facades\DB::table('advertisement_daily_metrics')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())->where('day','>=',now('UTC')->subDays(29)->toDateString())->selectRaw('COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(clicks),0) AS clicks, COUNT(DISTINCT day) AS measured_days')->first(),
   'campaigns'=>$campaigns,'campaign'=>$campaign,'campaignStatus'=>$campaignStatus,'adTotals'=>$adTotals,'runningCampaigns'=>(clone $ads)->visible()->count(),
   'contractTotals'=>(clone $ads)->whereNotNull('contract_currency')->whereNotNull('contract_minor')->selectRaw('contract_currency,sum(contract_minor) as amount')->groupBy('contract_currency')->orderBy('contract_currency')->pluck('amount','contract_currency')
  ])->header('Cache-Control','private, no-store');
 }
 public function export(Access $access){
  $access->requirePermission('analytics.view');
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
