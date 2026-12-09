@extends('admin.layout')
@section('title',$ad?'Edit campaign':'Create campaign')
@section('content')
<link rel="stylesheet" href="/css/advertisement-manager.css?v=2">
<div class="section-heading">
    <div><span class="eyebrow">ADVERTISEMENT MANAGEMENT</span><h1>{{ $ad?'Edit campaign':'Create campaign' }}</h1><p class="muted">{{ $ad?$ad->name:'Configure a creative, placement, schedule and sponsor.' }}</p></div>
    <a class="button secondary" href="{{ route('editorial.ads') }}">Back to campaigns</a>
</div>
<form method="post" action="{{ $ad?route('editorial.ads.update',$ad):route('editorial.ads.create') }}" enctype="multipart/form-data" class="form-grid ad-campaign-form">
    @csrf
    @include('admin.ad-form')
</form>
<script src="/js/ad-media-picker.js?v=1" defer></script>
@endsection
