@extends('layout')
@php($d=app(\App\Themes\Design::class)->current())
@section('title',\App\Themes\Edition::say('छोटा भिडियो','Shorts').' | '.$d['name'])
@section('content')
<section class="theme-section block-shorts standalone-shorts"><div class="section-heading"><h1>{{ \App\Themes\Edition::say('छोटा भिडियो','Shorts') }}</h1><a class="small-link" href="{{ \App\Themes\Edition::route('home') }}">{{ \App\Themes\Edition::say('गृहपृष्ठ','Home') }}</a></div>
<div class="section-grid shorts-feed-grid">
@forelse($shorts as $item)
@include('themes.story',['short'=>true,'lead'=>false,'excerpt'=>false])
@empty
<p>{{ \App\Themes\Edition::say('अहिले कुनै भिडियो छैन।','No published shorts yet.') }}</p>
@endforelse
</div>
@if($shorts->hasPages())<nav class="pagination" aria-label="Shorts pages">@if($shorts->previousPageUrl())<a href="{{ $shorts->previousPageUrl() }}" class="button secondary">← {{ \App\Themes\Edition::say('अघिल्लो','Previous') }}</a>@endif <span>{{ $shorts->currentPage() }} / {{ $shorts->lastPage() }}</span> @if($shorts->nextPageUrl())<a href="{{ $shorts->nextPageUrl() }}" class="button secondary">{{ \App\Themes\Edition::say('अर्को','Next') }} →</a>@endif</nav>@endif
</section>
@endsection
