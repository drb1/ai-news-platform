@extends('admin.layout')
@section('title','Shorts management')
@section('content')
<h1>Shorts management</h1><p class="muted">Published shorts appear in the independent Shorts feed, regardless of category or translation. <a href="{{ route('shorts') }}" target="_blank" rel="noopener">View public Shorts ↗</a></p>
<form method="post" action="{{ route('publisher.shorts.save') }}" class="card form-grid" data-editor-media-url="{{ route('editorial.media.editor-picker',[],false) }}">
@csrf
<h2>Create short</h2>
<label>Original language<select name="source_language"><option value="ne" @selected(old('source_language','ne')==='ne')>Nepali</option><option value="en" @selected(old('source_language')==='en')>English</option></select></label><label>Headline<input name="title" required maxlength="250" value="{{ old('title') }}"></label>
<label>Video ID<input name="youtube_id" required maxlength="11" pattern="[A-Za-z0-9_-]{11}" value="{{ old('youtube_id') }}"></label>
<label>Caption / description<textarea name="body" required rows="4">{{ old('body') }}</textarea></label>
<label>Shorts category<select name="category_id" required>@foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name_ne }} / {{ $cat->name_en }}</option>@endforeach</select></label>
<div data-editor-media-picker data-select-id="shorts-media-asset"><label>Search thumbnails<input type="search" data-editor-media-search maxlength="100" placeholder="Image name"></label><button type="button" class="button secondary" data-editor-media-find>Find images</button><label data-editor-media-results hidden>Results<select data-editor-media-options></select></label><button type="button" data-editor-media-use class="button secondary" hidden>Use selected image</button><button type="button" data-editor-media-next class="button secondary" hidden>More results</button><p data-editor-media-status role="status" class="muted"></p></div><label>Thumbnail<select name="media_asset_id" id="shorts-media-asset"><option value="">None</option>@if($selectedMedia)<option value="{{ $selectedMedia->id }}" selected>{{ $selectedMedia->name }}</option>@endif</select></label>
@if(app(\App\Editorial\Access::class)->can('articles.ai'))
<label class="checkbox"><input type="checkbox" name="generate_thumbnail" value="1" @checked(old('generate_thumbnail'))> AI generate a 9:14 thumbnail (save as draft first for review)</label>
@endif
<label>Status<select name="status"><option value="draft">Draft</option><option value="review">Review</option><option value="published">Published</option></select></label>
<button class="button">Create short</button>
</form>
<section class="card"><h2>Existing shorts</h2>
@foreach($shorts as $short)
<div class="cms-row"><a href="{{ route('publisher.shorts.edit',$short) }}">{{ $short->title }}</a> · {{ $short->status }} · {{ $short->youtube_id?:'No video' }} · <a href="{{ route('publisher.shorts.edit',$short) }}#ai-thumbnail">AI thumbnail</a></div>
@endforeach
{{ $shorts->links() }}
</section>
<script src="/js/editor-media-picker.js?v=2" defer></script>
@endsection