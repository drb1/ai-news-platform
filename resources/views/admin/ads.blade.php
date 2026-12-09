@extends('admin.layout')
@section('title','Advertisement management')
@section('content')
<div class="section-heading"><div><span class="eyebrow">COMMERCIAL</span><h1>Advertisement management</h1><p class="muted">Manage sponsors, schedules, creative assets, placements and campaign performance.</p></div><a class="button secondary" href="{{ route('editorial.analytics') }}">Campaign analytics</a></div>
<link rel="stylesheet" href="/css/advertisement-manager.css?v=1">
<div class="ad-manager-stats">
    @foreach(['running'=>'Running','scheduled'=>'Scheduled','paused'=>'Paused','expired'=>'Expired'] as $key=>$label)
    <a class="card ad-stat" href="{{ route('editorial.ads',['status'=>$key]) }}"><span>{{ $label }}</span><strong>{{ number_format($stats[$key]) }}</strong></a>
    @endforeach
    <div class="card ad-stat"><span>Total impressions</span><strong>{{ number_format($totals->impressions) }}</strong></div>
    <div class="card ad-stat"><span>Total clicks</span><strong>{{ number_format($totals->clicks) }}</strong></div>
</div>
<p class="muted">Running means enabled and within scheduled dates; it is displayed only in a published, rendered placement. All active campaigns in the same placement are stacked, newest first. No separate extra slot is needed. Existing designs and campaign records are retained. Impressions are first-party viewable impressions, not unique people.</p>
<p><a class="small-link" href="{{ route('design.index') }}#homepage-builder">Manage homepage placements</a> · <a class="small-link" href="{{ route('editorial.media') }}">Media library</a> · <a class="small-link" href="{{ route('editorial.analytics.export') }}">Export campaign CSV</a></p>
<section class="card cms-panel">
    <details>
        <summary><strong>Create campaign</strong></summary>
        <form method="post" action="{{ route('editorial.ads.create') }}" enctype="multipart/form-data" class="form-grid">@csrf @include('admin.ad-form',['ad'=>null])</form>
    </details>
</section>
<section class="card">
    <h2>Campaigns</h2>
    <form method="get" action="{{ route('editorial.ads') }}" class="ad-manager-filter">
        <label>Search<input name="q" value="{{ $q }}" placeholder="Campaign, advertiser or reference"></label>
        <label>Status<select name="status"><option value="">All statuses</option>@foreach(['running','scheduled','paused','expired'] as $state)<option value="{{ $state }}" @selected($status===$state)>{{ ucfirst($state) }}</option>@endforeach</select></label>
        <label>Placement<select name="placement"><option value="">All placements</option>@foreach($filterPlacements as $slot=>$label)<option value="{{ $slot }}" @selected($placement===$slot)>{{ $label }}</option>@endforeach</select></label>
        <button class="button">Filter</button><a class="button secondary" href="{{ route('editorial.ads') }}">Reset</a>
    </form>
    <p class="muted">{{ $ads->total() }} matching campaigns</p>
    <div class="ad-manager-list">
    @forelse($ads as $ad)
        <article class="ad-manager-row">
            <div class="ad-manager-creative">
                @if($ad->media)<img src="{{ route('editorial.media.image',$ad->media) }}" alt="{{ $ad->media->alt_text ?: $ad->name }}" loading="lazy" decoding="async">@else<span>No creative</span>@endif
            </div>
            <div>
                <strong>{{ $ad->name }}</strong>
                <p class="muted">{{ $ad->advertiser ?: 'No advertiser specified' }} · {{ $filterPlacements[$ad->placement]??$ad->placement }}</p>
                <span class="ad-state ad-state-{{ $ad->campaignStatus() }}">{{ ucfirst($ad->campaignStatus()) }}</span>
                @if(!in_array($ad->placement,$enabled,true))<span class="ad-state">Placement not published</span>@endif
                <p>{{ $ad->starts_at->format('d M Y H:i') }} UTC — {{ $ad->ends_at?->format('d M Y H:i') ?? 'No expiry' }}</p>
                @if($ad->contract_currency && $ad->contract_minor!==null)<p class="muted">Contract: {{ $ad->contract_currency }} {{ number_format($ad->contract_minor/100,2) }} · {{ $ad->contract_reference ?: 'No reference' }}</p>@endif
                @if($ad->media)
                    @php
                        $creativeVariants=\App\Editorial\AdImageDelivery::presentation($ad->media)['variants'];
                    @endphp
                    <p class="muted">{{ $creativeVariants?'Responsive creative prepared':'Original creative — optimisation pending or original retained' }}</p>
                @endif
            </div>
            <div class="ad-manager-metrics">
                <span><strong>{{ number_format($ad->impressions) }}</strong> impressions</span>
                <span><strong>{{ number_format($ad->clicks) }}</strong> clicks</span>
                <span><strong>{{ $ad->impressions?number_format(100*$ad->clicks/$ad->impressions,2):'0.00' }}%</strong> CTR</span>
                <form method="post" action="{{ route('editorial.ads.status',$ad) }}">@csrf<input type="hidden" name="active" value="{{ $ad->active?'0':'1' }}"><button class="button secondary">{{ $ad->active?'Pause':'Enable' }}</button></form>
            </div>
            <details class="ad-manager-edit"><summary>Edit campaign</summary><form method="post" action="{{ route('editorial.ads.update',$ad) }}" enctype="multipart/form-data" class="form-grid">@csrf @include('admin.ad-form')</form></details>
        </article>
    @empty
        <p>No campaigns match these filters.</p>
    @endforelse
    </div>
    {{ $ads->links() }}
</section>
@endsection
