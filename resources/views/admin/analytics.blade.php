@extends('admin.layout')
@section('title','Publisher analytics')
@section('content')
<div class="newsroom-analytics">
<div class="section-heading"><div><span class="eyebrow">PERFORMANCE</span><h1>Publisher analytics</h1><p class="muted">Publishing activity, readership counters and advertising performance.</p></div><a class="button secondary" href="{{ route('editorial.analytics.export') }}">Download all campaigns CSV</a></div>
<section class="card analytics-period">
<form method="get" action="{{ route('editorial.analytics') }}" class="cms-filters">
<label>Publication period<select name="days">@foreach([7,30,90,365] as $n)<option value="{{ $n }}" @selected($n===$days)>Last {{ $n }} days</option>@endforeach</select></label>
<input type="hidden" name="campaign" value="{{ $campaign }}"><input type="hidden" name="campaign_status" value="{{ $campaignStatus }}">
<div><button class="button">Apply period</button></div><p class="muted">{{ $since->format('d M Y') }} – {{ $until->format('d M Y') }}</p>
</form><p class="muted">The period filters publication dates only. Views, reader accounts, comments and ad counters are cumulative, not unique visitors or historical traffic.</p>
</section>
<div class="analytics-kpis">
@foreach([['Published in period',$published,'Selected publication dates'],['Lifetime views of period articles',$periodArticleViews,'Not views during the selected dates'],['All published article views',$allViews,'Lifetime counters of currently published articles'],['Registered readers',$readers,'All registered accounts'],['Approved comments',$comments,'Current approved comments'],['Published articles',$allPublished,'All currently published articles']] as [$label,$value,$note])
<section class="card analytics-kpi"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong><small>{{ $note }}</small></section>
@endforeach
</div>
<div class="analytics-columns">
<section class="card"><h2>Publication trend</h2><p class="muted">{{ $bucketDays===1?'Daily':'Seven-day buckets' }} counts of currently published articles.</p>
@if($published)
@php $peak=max(1,max(array_column($timeline,'count'))); @endphp
<div class="analytics-chart-scroll" role="region" aria-label="Publication counts chart" tabindex="0"><div class="analytics-chart" style="grid-template-columns:repeat({{ count($timeline) }},minmax(25px,1fr))">
@foreach($timeline as $point)<div class="analytics-column" title="{{ $point['label'] }}: {{ $point['count'] }} articles"><span class="analytics-bar-value">{{ $point['count'] }}</span><div class="analytics-bar-space"><div class="analytics-bar" style="height:{{ round(100*$point['count']/$peak,2) }}%"></div></div><small>{{ $point['label'] }}</small></div>@endforeach
</div></div>
<details class="analytics-data"><summary>View publication counts as table</summary><div class="table-scroll" tabindex="0" role="region" aria-label="Publication counts"><table><thead><tr><th>Publication date</th><th class="analytics-num">Articles</th></tr></thead><tbody>@foreach($timeline as $point)<tr><td>{{ $point['label'] }}</td><td class="analytics-num">{{ $point['count'] }}</td></tr>@endforeach</tbody></table></div></details>
@else<div class="empty">No articles published in the selected period.</div>@endif
</section>
<section class="card"><h2>Publication by primary category</h2><p class="muted">Each article is counted once using its primary category.</p>
<div class="analytics-category-list">
@forelse($categoryTotals as $id=>$count)
<div class="analytics-category"><div><span>{{ $categories->get($id)?->name_en??'Unknown category' }}</span><strong>{{ number_format($count) }}</strong></div><div class="analytics-track"><span style="width:{{ round(100*$count/max(1,$published),2) }}%"></span></div><small>{{ number_format(100*$count/max(1,$published),1) }}% of publications</small></div>
@empty<div class="empty">No category activity in this period.</div>@endforelse
</div></section></div>
<section class="card"><h2>Most viewed articles</h2><p class="muted">Top 20 currently published articles by lifetime views, regardless of the publication period.</p><div class="table-scroll" tabindex="0" role="region" aria-label="Most viewed articles"><table><thead><tr><th scope="col">Rank</th><th scope="col">Headline</th><th scope="col">Published</th><th scope="col" class="analytics-num">Views</th></tr></thead><tbody>@forelse($top as $article)<tr><td>{{ $loop->iteration }}</td><td><a class="small-link" href="{{ route('admin.edit',$article) }}">{{ $article->title }}</a></td><td>{{ $article->published_at?->format('d M Y') }}</td><td class="analytics-num">{{ number_format($article->views) }}</td></tr>@empty<tr><td colspan="4">No published articles yet.</td></tr>@endforelse</tbody></table></div></section>
<section class="card"><div class="section-heading"><div><h2>Advertising performance</h2><p class="muted">All campaigns · cumulative impressions and clicks</p></div><a class="button secondary" href="{{ route('editorial.ads') }}">Manage campaigns</a></div>
<div class="analytics-kpis analytics-ad-kpis">
@foreach([['Campaigns',number_format($adTotals->total),$runningCampaigns.' running'],['Impressions',number_format($adTotals->impressions),'Lifetime recorded impressions'],['Clicks',number_format($adTotals->clicks),'Lifetime recorded clicks'],['CTR',$adTotals->impressions?number_format(100*$adTotals->clicks/$adTotals->impressions,2).'%':'—','Clicks divided by impressions']] as [$label,$value,$note])<div class="analytics-kpi analytics-inner-kpi"><span>{{ $label }}</span><strong>{{ $value }}</strong><small>{{ $note }}</small></div>@endforeach
</div>
<h3>Measured activity in the last 30 days (UTC)</h3><p>{{ number_format($recentAdMetrics->impressions) }} impressions · {{ number_format($recentAdMetrics->clicks) }} clicks · {{ $recentAdMetrics->impressions?number_format(100*$recentAdMetrics->clicks/$recentAdMetrics->impressions,2).'%':'—' }} CTR</p><p class="muted">Daily measurement started after the sponsorship reporting update. These are recorded events only; blocked, failed or opted-out requests are not estimated.</p>
<h3>Agreed contract values</h3><p class="muted">Contract amounts, not collected revenue. Totals are separate for each currency.</p>
<div class="analytics-contracts">@forelse($contractTotals as $currency=>$amount)<div><span>{{ $currency }}</span><strong>{{ number_format($amount/100,2) }}</strong></div>@empty<p class="muted">No contract amounts recorded.</p>@endforelse</div>
<form method="get" class="cms-filters" action="{{ route('editorial.analytics') }}"><input type="hidden" name="days" value="{{ $days }}"><label>Search campaigns<input name="campaign" value="{{ $campaign }}" maxlength="100" placeholder="Campaign or advertiser"></label><label>Campaign status<select name="campaign_status"><option value="">All statuses</option>@foreach(['running','scheduled','paused','expired'] as $status)<option value="{{ $status }}" @selected($campaignStatus===$status)>{{ ucfirst($status) }}</option>@endforeach</select></label><div class="newsroom-actions"><button class="button secondary">Filter table</button><a class="small-link" href="{{ route('editorial.analytics',['days'=>$days]) }}">Reset</a></div></form>
<p class="muted">{{ $campaigns->total() }} matching campaigns. Filters apply to the table only.</p>
<div class="table-scroll" tabindex="0" role="region" aria-label="Advertising campaigns"><table><thead><tr><th>Campaign / advertiser</th><th>Status</th><th class="analytics-num">Impressions</th><th class="analytics-num">Clicks</th><th class="analytics-num">CTR</th><th class="analytics-num">Contract</th></tr></thead><tbody>@forelse($campaigns as $ad)<tr><td><a class="small-link" href="{{ route('editorial.sponsorship.report',$ad) }}">{{ $ad->name }}</a><small class="muted cms-block">{{ $ad->advertiser }}</small></td><td><span class="status {{ $ad->campaignStatus()==='running'?'published':($ad->campaignStatus()==='scheduled'?'scheduled':'') }}">{{ ucfirst($ad->campaignStatus()) }}</span></td><td class="analytics-num">{{ number_format($ad->impressions) }}</td><td class="analytics-num">{{ number_format($ad->clicks) }}</td><td class="analytics-num">{{ $ad->impressions?number_format(100*$ad->clicks/$ad->impressions,2).'%':'—' }}</td><td class="analytics-num">{{ $ad->contract_currency }} {{ $ad->contract_minor!==null?number_format($ad->contract_minor/100,2):'—' }}</td></tr>@empty<tr><td colspan="6">No matching campaigns.</td></tr>@endforelse</tbody></table></div>{{ $campaigns->links() }}</section>
</div>
@endsection
