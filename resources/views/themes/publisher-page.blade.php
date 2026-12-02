@extends('layout')
@php
    $en=\App\Themes\Edition::english();
    $title=match($page){'about'=>$en?'About us':'हाम्रो बारेमा','team'=>$en?'Editorial team':'सम्पादकीय टोली','contact'=>$en?'Contact us':'सम्पर्क'};
    $content=$profile[$page.($en?'_en':'_ne')]??'';
@endphp
@section('title',$title)
@section('content')
<article class="article-page"><h1>{{ $title }}</h1>
@if($content)
<div class="article-body">{{ $content }}</div>
@else
<p>{{ \App\Themes\Edition::say('जानकारी चाँडै उपलब्ध हुनेछ।','Publisher information will be available soon.') }}</p>
@endif
@if($page==='contact' && !empty($profile['contact_email']))
<p><a href="mailto:{{ $profile['contact_email'] }}">{{ $profile['contact_email'] }}</a></p>
@endif
</article>
@endsection