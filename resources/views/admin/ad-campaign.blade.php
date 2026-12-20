@extends('admin.layout')
@section('title',$ad?'Edit campaign':'Create campaign')
@section('content')
<link rel="stylesheet" href="/css/advertisement-manager.css?v=3">
<div class="section-heading">
    <div><span class="eyebrow">ADVERTISEMENT MANAGEMENT</span><h1>{{ $ad?'Edit campaign':'Create campaign' }}</h1><p class="muted">{{ $ad?$ad->name:'Configure a creative, placement, schedule and sponsor.' }}</p></div>
    <a class="button secondary" href="{{ route('editorial.ads') }}">Back to campaigns</a>
</div>
@if($ad)<p><a class="button secondary" href="{{ route('editorial.sponsorship.report',$ad) }}">Advertiser performance report</a></p>@endif
@if($ad && $selected)
<section class="card"><h2>Creative optimisation</h2><p><strong>{{ $optimisation['status'] }}</strong> · Attempts: {{ $optimisation['attempts'] }}</p>
<p class="muted">{{ $selected->videoMime()?'Video is delivered in its original format; image optimisation is not applicable.':'New images are processed automatically. The original remains available if conversion fails or offers no size saving.' }}</p>
@if($optimisation['original_bytes'])<p>Original: {{ number_format($optimisation['original_bytes']/1024,1) }} KB</p>@endif
@foreach($optimisation['variants'] as $variant)<p>{{ $variant['width'] }}px WebP: {{ number_format($variant['bytes']/1024,1) }} KB @if($optimisation['original_bytes']) ({{ number_format(100*(1-$variant['bytes']/$optimisation['original_bytes']),1) }}% smaller) @endif</p>@endforeach
@if($selected->id===$ad->media_asset_id && $optimisation['retry'])<form method="post" action="{{ route('editorial.ads.optimisation',$ad) }}">@csrf<button class="button secondary">Retry optimisation</button></form>@endif
</section>
@endif
<form method="post" action="{{ $ad?route('editorial.ads.update',$ad):route('editorial.ads.create') }}" enctype="multipart/form-data" class="form-grid ad-campaign-form">
    @csrf
    @include('admin.ad-form')
</form>
<script src="/js/ad-media-picker.js?v=2" defer></script>
@endsection
