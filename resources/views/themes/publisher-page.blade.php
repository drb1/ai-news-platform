@extends('layout')
@php
    $en=\App\Themes\Edition::english();
    $title=match($page){'about'=>$en?'About us':'हाम्रो बारेमा','team'=>$en?'Editorial team':'सम्पादकीय टोली','contact'=>$en?'Contact us':'सम्पर्क','privacy'=>$en?'Privacy policy':'गोपनीयता नीति','terms'=>$en?'Terms of use':'प्रयोगका सर्तहरू'};
    $content=\App\Editorial\PublisherPageContent::html($profile,$page.($en?'_en':'_ne'));
@endphp
@section('title',$title)
@section('content')
<article class="article-page"><h1>{{ $title }}</h1>
@if($content)
<div class="article-body">{!! $content !!}</div>
@else
<p>{{ \App\Themes\Edition::say('जानकारी चाँडै उपलब्ध हुनेछ।','Publisher information will be available soon.') }}</p>
@endif
@if($page==='about')
@if(!empty($profile['legal_name']))<p>{{ \App\Themes\Edition::say('प्रकाशक','Publisher') }}: {{ $profile['legal_name'] }}</p>@endif
@if(!empty($profile['registration_number']))<p>{{ \App\Themes\Edition::say('दर्ता नम्बर','Registration number') }}: {{ $profile['registration_number'] }}</p>@endif
@endif
@if($page==='contact')
@if(!empty($profile['contact_phone']))<p>{{ \App\Themes\Edition::say('फोन','Telephone') }}: {{ $profile['contact_phone'] }}</p>@endif
@if(!empty($profile['contact_address']))<p style="white-space:pre-line">{{ $profile['contact_address'] }}</p>@endif
@endif
@if(in_array($page,['privacy','contact'],true) && !empty($profile['contact_email']))
<p><a href="mailto:{{ $profile['contact_email'] }}">{{ $profile['contact_email'] }}</a></p>
@endif
</article>
@endsection