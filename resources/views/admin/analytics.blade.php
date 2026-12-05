@extends('admin.layout')
@section('title','Publisher analytics')
@section('content')
<h1>Publisher analytics</h1><p class="muted">Views and advertising counts are cumulative counters, not unique people or historical daily traffic. Contract values are agreed amounts, not collected revenue.</p>
<form method="get"><label>Publication period<select name="days">@foreach([7,30,90,365] as $n)<option value="{{ $n }}" @selected($n===$days)>Last {{ $n }} days</option>@endforeach</select></label><button class="button">Apply</button></form>
<section class="card"><h2>Audience and publishing</h2><div class="cms-fields"><div><strong>{{ number_format($published) }}</strong><p>Published articles in period</p></div><div><strong>{{ number_format($periodArticleViews) }}</strong><p>Lifetime views of articles published in period</p></div><div><strong>{{ number_format($allViews) }}</strong><p>All current published articles — lifetime views</p></div><div><strong>{{ number_format($readers) }}</strong><p>Registered readers</p></div><div><strong>{{ number_format($comments) }}</strong><p>Approved comments</p></div></div>
<h3>Publication by category</h3>
@forelse($categoryTotals as $id=>$count)
<p>{{ $categories->get($id)?->name_en??'Category' }}: {{ $count }}</p>
@empty
<p>No publication in this period.</p>
@endforelse
<h3>Most viewed articles (all time)</h3><div class="table-scroll"><table><thead><tr><th>Headline</th><th>Views</th></tr></thead><tbody>@foreach($top as $article)<tr><td>{{ $article->title }}</td><td>{{ number_format($article->views) }}</td></tr>@endforeach</tbody></table></div></section>
<section class="card"><h2>Advertising</h2><p><a href="{{ route('editorial.analytics.export') }}">Download campaign CSV</a></p>
@foreach($contractTotals as $currency=>$amount)
<p>Agreed contract value (all campaigns): {{ $currency }} {{ number_format($amount/100,2) }}</p>
@endforeach
<div class="table-scroll"><table><thead><tr><th>Campaign / advertiser</th><th>Impressions</th><th>Clicks</th><th>CTR</th><th>Contract</th></tr></thead><tbody>@foreach($campaigns as $ad)<tr><td>{{ $ad->name }}<small>{{ $ad->advertiser }}</small></td><td>{{ number_format($ad->impressions) }}</td><td>{{ number_format($ad->clicks) }}</td><td>{{ $ad->impressions?number_format(100*$ad->clicks/$ad->impressions,2).'%':'—' }}</td><td>{{ $ad->contract_currency }} {{ $ad->contract_minor!==null?number_format($ad->contract_minor/100,2):'—' }}</td></tr>@endforeach</tbody></table></div>{{ $campaigns->links() }}</section>
@endsection
