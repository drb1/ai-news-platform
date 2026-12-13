@extends('admin.layout')
@section('title','Content builder')
@section('content')
<div class="section-heading"><div><a href="{{ route('cms.index') }}">← Website workspace</a><h1>{{ $entry->exists?'Edit':'Create' }} {{ $entry->type }}</h1><p class="muted">Build a page with structured sections. Choose Save draft to preserve the current live content.</p></div></div>
@php($data=$entry->draft??[])
<form method="post" action="{{ $entry->exists?route('cms.save',$entry->id):route('cms.store') }}" data-cms-builder>
@csrf
@if($entry->exists) @method('PUT') @endif
<input type="hidden" name="type" value="{{ $entry->type }}"><input type="hidden" name="revision" value="{{ $entry->revision }}">
<section class="card"><h2>Content details</h2><label>Title<input name="title" required maxlength="200" value="{{ old('title',$data['title']??'') }}"></label>
<label>URL slug <small>For the homepage use home. Letters, numbers and hyphens only.</small><input name="slug" maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" required value="{{ old('slug',$entry->slug) }}" @readonly($entry->exists)></label>
<label>Language @if($entry->exists)<input type="hidden" name="locale" value="{{ $entry->locale }}"><strong>{{ strtoupper($entry->locale) }}</strong>@else<select name="locale"><option value="en" @selected(old('locale','en')==='en')>English</option><option value="ne" @selected(old('locale')==='ne')>Nepali</option></select>@endif</label>
<label>Short description<textarea name="summary" maxlength="500" rows="3">{{ old('summary',$data['summary']??'') }}</textarea></label>
<label>SEO description<textarea name="seo_description" maxlength="320" rows="2">{{ old('seo_description',$data['seo_description']??'') }}</textarea></label>
@if($entry->type==='page')<label><input type="checkbox" name="navigation" value="1" @checked(old('navigation',$data['navigation']??false))> Show page in website navigation</label>@endif
@foreach(\App\Cms\WebsiteTypes::FIELDS[$entry->type]??[] as $key=>$label)<label>{{ $label }}<input name="fields[{{ $key }}]" maxlength="500" value="{{ old('fields.'.$key,$data['fields'][$key]??'') }}"></label>@endforeach
</section>
<link rel="stylesheet" href="/css/cms-builder.css?v=1"><div class="cms-builder-layout"><section class="card"><h2>Page sections</h2><p class="muted">Arrange sections in order, then save. Images are selected from your media library.</p><div data-cms-blocks>
@foreach(old('blocks',$data['blocks']??[]) as $i=>$block)
@include('cms.section-fields',['index'=>$loop->index,'block'=>$block,'assets'=>$assets])
@endforeach
</div><button type="button" class="button secondary" data-cms-add>Add section</button><noscript><p>JavaScript is required to add or reorder sections. Existing section fields can still be edited.</p></noscript></section><aside class="card cms-builder-preview" aria-label="Live content preview"><h2>Live preview</h2><p class="muted">Illustrative layout of the current unsaved content.</p><div data-cms-preview></div></aside></div>
<section class="card"><h2>Publishing</h2><div style="display:flex;gap:8px;flex-wrap:wrap"><button class="button secondary" name="action" value="draft">Save draft</button><button class="button" name="action" value="publish">Publish</button>@if($entry->published_at)<button class="button secondary" name="action" value="unpublish">Unpublish</button>@endif</div></section>
</form>
<template id="cms-block-template">@include('cms.section-fields',['index'=>0,'block'=>['type'=>'text'],'assets'=>$assets])</template>
<script src="/js/cms-builder.js?v=1" defer></script>
@endsection
