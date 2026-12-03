@extends('admin.layout')
@section('title','Edit translation')
@section('content')
<h1>Edit {{ $article->targetLanguage()==='en'?'English':'Nepali' }} translation</h1><p>Each text segment retains the original formatting and image placement. Saving does not publish the replacement.</p>
<form id="translation-form" method="post" action="{{ route('admin.translationSave',[$article,$output]) }}" class="card form-grid">@csrf
<input type="hidden" name="version" value="{{ $version }}"><input type="hidden" name="segments_json" id="segments-json">
<label>Translated headline<input name="title" value="{{ old('title',$payload['title']) }}" required maxlength="250"></label>
@foreach($source as $i=>$segment)
<div class="two-fields"><p lang="{{ $article->sourceLanguage() }}">{{ $segment }}</p><label>Translation {{ $i+1 }}<textarea name="segments[{{ $i }}]" lang="{{ $article->targetLanguage() }}" required rows="3">{{ old('segments.'.$i,$translated[$i]??'') }}</textarea></label></div>
@endforeach
<label>Summary points (one per line)<textarea name="summary" rows="5">{{ old('summary',implode("\n",$payload['summary_points']??[])) }}</textarea></label><button class="button">Save for editorial approval</button></form>
<script src="/js/translation-edit.js" defer></script>
@endsection