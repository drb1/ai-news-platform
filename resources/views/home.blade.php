@extends('layout')
@php
    $en=\App\Themes\Edition::english();
    $d=app(\App\Themes\Design::class)->current();
    $isLead=$d['template']==='lead';
    request()->attributes->set('demo.has_articles',\App\Editorial\DemoNews::allowed() && \App\Models\Article::visible()->where('is_demo',true)->exists());
@endphp
@section('title',($search??'')!==''?\App\Themes\Edition::say('खोजी | ','Search | ').$d['name']:($category?\App\Themes\Edition::category($category).' | '.$d['name']:$d['name']))
@section('meta')
@if($category)
@include('themes.breadcrumbs-json',['crumbs'=>[['name'=>$en?'Home':'गृहपृष्ठ','url'=>route($en?'home.en':'home')],['name'=>\App\Themes\Edition::category($category),'url'=>route($en?'category.en':'category',$category->slug)]]])
@endif
@endsection
@section('content')
@if($category || ($search??'')!=='' || $articles->currentPage()>1)
    @include('themes.category-list',['shortsListing'=>false])

@else
    @include('themes.home-first-page')
@endif
@if(!$category && ($search??'')!=='')
<div class="pagination">
    @if($articles->previousPageUrl())
        <a class="button secondary" href="{{ $articles->previousPageUrl() }}">{{ \App\Themes\Edition::say('← अघिल्लो','← Previous') }}</a>
    @endif
    @if($articles->nextPageUrl())
        <a class="button secondary" href="{{ $articles->nextPageUrl() }}">{{ \App\Themes\Edition::say('अर्को →','Next →') }}</a>
    @endif
</div>
@endif
@endsection