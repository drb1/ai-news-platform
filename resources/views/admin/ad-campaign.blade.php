@extends('admin.layout')
@section('title',$ad?'Edit campaign':'Create campaign')
@section('content')
<link rel="stylesheet" href="/css/advertisement-manager.css?v=4">
<div class="section-heading">
    <div><span class="eyebrow">ADVERTISEMENT MANAGEMENT</span><h1>{{ $ad?'Edit campaign':'Create campaign' }}</h1><p class="muted">{{ $ad?$ad->name:'Configure a creative, placement, schedule and sponsor.' }}</p></div>
    <a class="button secondary" href="{{ route('editorial.ads') }}">Back to campaigns</a>
</div>
@if($ad && $selected && (int)$selected->id===(int)$ad->media_asset_id)
<section class="card" data-optimisation-source="{{ route('editorial.ads.optimisation-status',[],false) }}" data-optimisation-id="{{ $ad->id }}"><h2>Creative optimisation</h2>@include('admin.ad-optimisation-indicator',['state'=>$optimisation])<p>Attempts: <span data-optimisation-attempts>{{ $optimisation['attempts'] }}</span></p>
<p class="muted">New creatives are processed automatically. The original remains available if conversion fails or offers no size saving.</p>
<div data-optimisation-sizes>@if($optimisation['original_bytes'])<p>Original: {{ number_format($optimisation['original_bytes']/1024,1) }} KB</p>@endif
@foreach($optimisation['variants'] as $variant)<p>{{ $variant['width'] }}px WebP: {{ number_format($variant['bytes']/1024,1) }} KB @if($optimisation['original_bytes']) ({{ number_format(100*(1-$variant['bytes']/$optimisation['original_bytes']),1) }}% smaller) @endif</p>@endforeach</div>
<form data-optimisation-retry data-ad-busy="Queuing retry…" method="post" action="{{ route('editorial.ads.optimisation',$ad) }}" @if(!$optimisation['retry']) hidden @endif>@csrf<button class="button secondary">Retry optimisation</button></form>
</section>
@endif
<form method="post" action="{{ $ad?route('editorial.ads.update',$ad):route('editorial.ads.create') }}" enctype="multipart/form-data" class="form-grid ad-campaign-form" data-ad-busy="Saving campaign…">
    @csrf
    @include('admin.ad-form')
</form>
<script src="/js/ad-media-picker.js?v=1" defer></script>
<script src="/js/ad-loading.js?v=1" defer></script>
@endsection
