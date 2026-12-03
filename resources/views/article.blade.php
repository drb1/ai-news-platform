@extends('layout')
@php
    $headline=$english?$translation->payload['title']:$article->title;
    $body=$english?$translation->payload['body']:$article->body;
    $readingMinutes=\App\Editorial\ArticleText::readingMinutes($body,$english?'plain':($article->body_format??'plain'));
    $readingLabel=$english?$readingMinutes.' min read':strtr((string)$readingMinutes,array_combine(str_split('0123456789'),['०','१','२','३','४','५','६','७','८','९'])).' मिनेट पढाइ';
    $summary=$article->approved('summary');
    $audio=$article->approved('audio');
    $shareUrl=route($english?'article.en':'article',$article->slug);
    $shareDescription=\Illuminate\Support\Str::limit((!$english && $article->seo_description)?$article->seo_description:(!$english?\App\Editorial\ArticleText::plain($body,$article->body_format??'plain'):$body),160);
    $shareImage=$article->image_path?route('article.image',$article->slug):null;
    $shareSite=app(\App\Themes\Design::class)->current()['name'];
@endphp
@section('lang', $english?'en':'ne')
@section('title', $headline.' | '.app(\App\Themes\Design::class)->current()['name'])
@section('description', (!$english && $article->seo_description) ? $article->seo_description : \Illuminate\Support\Str::limit(!$english?\App\Editorial\ArticleText::plain($body,$article->body_format??'plain'):$body,155))
@section('meta')
@if(!$article->is_demo)
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'NewsArticle','headline'=>$headline,'description'=>$shareDescription,'datePublished'=>$article->published_at->toAtomString(),'dateModified'=>$article->updated_at->toAtomString(),'inLanguage'=>$english?'en':'ne','mainEntityOfPage'=>$shareUrl,'author'=>['@type'=>'Person','name'=>$article->byline()],'publisher'=>['@type'=>'Organization','name'=>$shareSite],'image'=>$shareImage?[$shareImage]:[]],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>
@endif
<meta property="og:type" content="article">
<meta property="og:site_name" content="{{ $shareSite }}">
<meta property="og:title" content="{{ $headline }}">
<meta property="og:description" content="{{ $shareDescription }}">
<meta property="og:url" content="{{ $shareUrl }}">
<meta property="og:locale" content="{{ $english?'en_GB':'ne_NP' }}">
@if($shareImage)
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:alt" content="{{ $headline }}">
@endif
<meta property="article:published_time" content="{{ $article->published_at->toAtomString() }}">
<meta name="twitter:card" content="{{ $shareImage?'summary_large_image':'summary' }}">
<meta name="twitter:title" content="{{ $headline }}">
<meta name="twitter:description" content="{{ $shareDescription }}">
@if($shareImage)
    <meta name="twitter:image" content="{{ $shareImage }}">
@endif
@if($article->is_demo)
<meta name="robots" content="noindex,nofollow">
@endif
<link rel="canonical" href="{{ route($english?'article.en':'article',$article->slug) }}"><link rel="alternate" hreflang="ne" href="{{ route('article',$article->slug) }}">@if($translation)<link rel="alternate" hreflang="en" href="{{ route('article.en',$article->slug) }}">@endif
@endsection
@section('content')
<article class="article-page">@include('advertisement',['placement'=>'article_top'])<a class="eyebrow" href="{{ \App\Themes\Edition::route('category',$article->category->slug) }}">{{ $english?$article->category->name_en:$article->category->name_ne }}</a><h1>{{ $headline }}</h1>
<div class="article-utility"><div class="article-meta"><div class="article-byline-date"><span class="article-author">{{ $article->byline() }}</span><time datetime="{{ $article->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($article->published_at,false,true) }} UK</time></div><span class="article-reading-time" title="{{ $english?'Estimated reading time':'अनुमानित पढ्ने समय' }}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>{{ $readingLabel }}</span></span></div>
@include('themes.share')
@if($translation)<a class="button secondary edition-article" href="{{ route($english?'article':'article.en',$article->slug) }}">{{ $english?'नेपालीमा पढ्नुहोस्':'Read in English' }} ↗</a>@endif
</div>
@if($article->image_path)
    <figure>
        <img class="article-image" src="{{ route('article.image',$article->slug) }}" alt="{{ $headline }}">
        @if($article->image_credit)
            <figcaption>Photo: {{ $article->image_credit }}</figcaption>
        @endif
    </figure>
@endif

@if($article->youtube_id)
    <div class="video-action">
        <a class="button" href="https://www.youtube.com/watch?v={{ $article->youtube_id }}" target="_blank" rel="noopener noreferrer">▶ Watch video</a>
    </div>
@endif

@if($audio)
    <div class="article-tools">
        <span class="audio-label">{{ $english?'Listen in Nepali':'समाचार सुन्नुहोस्' }}</span>
    </div>
    <div class="audio-box">
        <span class="eyebrow">AI AUDIO • नेपाली</span>
        <audio controls preload="none" src="{{ route('article.audio',$article->slug) }}">Audio is not supported by your browser.</audio>
        <small>AI-generated narration reviewed by the newsroom.</small>
    </div>
@endif

@if($english && !empty($translation->payload['summary_points']))
<section class="summary"><span class="eyebrow">AI SUMMARY</span><h2>Article summary</h2><ul>@foreach($translation->payload['summary_points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@unless($article->is_demo)<small>Reviewed by the newsroom.</small>@endunless</section>
@endif
@if(!$english && $summary)<section class="summary"><span class="eyebrow">{{ $article->is_demo?'DEMO SUMMARY':'AI SUMMARY' }}</span><h2>समाचार सारांश</h2><ul>@foreach($summary->payload['points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@unless($article->is_demo)<small>एआईद्वारा तयार गरिएको तथा सम्पादकीय समीक्षा गरिएको सारांश।</small>@endunless</section>@endif
@if($english && !$article->is_demo)<p class="disclosure">AI-assisted English translation reviewed by the newsroom.</p>@endif

<div class="article-body formatted">
@foreach(app(\App\Editorial\ArticleBlocks::class)->build($article,$body,$english) as $block)
    @if($block['type']==='text')
        {!! $block['html'] !!}
    @elseif($block['type']==='image')
        <figure class="inline-news-image"><img src="{{ route('article.inlineImage',['article'=>$article->slug,'asset'=>$block['asset']->id]) }}" alt="{{ $block['asset']->alt_text??'' }}" loading="lazy" decoding="async"><figcaption>{{ $block['caption'] }} @if($block['asset']->credit) · {{ $block['asset']->credit }} @endif</figcaption></figure>
    @else
        @include('advertisement',['placement'=>$block['slot']])
    @endif
@endforeach
</div> @include('advertisement',['placement'=>'article_bottom'])
</article>
@include('themes.comments')
@include('themes.related')
@endsection
