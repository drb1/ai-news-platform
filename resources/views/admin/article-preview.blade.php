@extends('admin.layout')
@section('title','Article preview')
@section('content')
<div class="section-heading"><div><span class="eyebrow">PRIVATE EDITORIAL PREVIEW</span><h1>Saved article preview</h1><p class="muted">This preview uses the last saved revision, including unapproved AI text where selected. It does not publish anything.</p></div><a class="button secondary" href="{{ route('admin.edit',$article) }}">Back to editor</a></div>
<div class="card" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px">
<span class="status {{ $article->status }}">{{ ucfirst($article->status) }}</span>
<a class="button {{ $language==='ne'?'':'secondary' }}" href="{{ route('admin.preview',['article'=>$article,'language'=>'ne']) }}" @if($language==='ne') aria-current="page" @endif @if($article->sourceLanguage()!=='ne'&&!$hasTranslation) hidden @endif>नेपाली</a>
<a class="button {{ $language==='en'?'':'secondary' }}" href="{{ route('admin.preview',['article'=>$article,'language'=>'en']) }}" @if($language==='en') aria-current="page" @endif @if($article->sourceLanguage()!=='en'&&!$hasTranslation) hidden @endif>English</a>
@if(!$hasTranslation)
<span class="muted">Translation not yet available.</span>
@endif
</div>
<article class="card" style="max-width:860px;margin-inline:auto;overflow-wrap:anywhere" lang="{{ $language }}">
<p class="muted">{{ $language==='en'?$article->category?->name_en:$article->category?->name_ne }}</p>
<h1 style="font-size:clamp(26px,3vw,44px);line-height:1.35">{{ $title }}</h1>
<p class="muted">{{ $article->byline() }}</p>
@if($article->image_path)
<figure style="margin:18px 0"><img style="display:block;width:100%;height:auto;border-radius:10px" src="{{ route('admin.previewImage',$article) }}" alt="">@if($article->image_credit)
<figcaption class="muted">{{ $article->image_credit }}</figcaption>
@endif
</figure>
@endif
@if(!empty($summary))
<section style="border-inline-start:3px solid var(--red);padding:12px 16px;margin-block:18px;background:var(--soft)"><strong>{{ $language==='en'?'AI summary':'AI सारांश' }}</strong><p>{{ implode(' ',$summary) }}</p></section>
@endif
<div class="formatted article-body">{!! \App\Editorial\ArticleText::html($body,$format) !!}</div>
</article>
@endsection
