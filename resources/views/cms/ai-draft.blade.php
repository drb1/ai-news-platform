@extends('admin.layout')
@section('title','AI page drafting')
@section('content')
<div class="section-heading"><div><a href="{{ route('cms.index') }}">← Website workspace</a><h1>AI page drafting</h1><p class="muted">Review and edit the suggestion before saving or publishing. The existing live website is unchanged.</p></div></div>
<section class="card"><form method="post" action="{{ route('cms.store') }}">@csrf<input type="hidden" name="type" value="page"><input type="hidden" name="revision" value="1"><input type="hidden" name="locale" value="{{ $locale }}">
<label>Title<input name="title" required maxlength="200" value="{{ $draft['title'] }}"></label><label>New URL slug<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120" placeholder="about"></label>
<label>Summary<textarea name="summary" maxlength="500">{{ $draft['summary'] }}</textarea></label><label>SEO description<textarea name="seo_description" maxlength="320">{{ $draft['seo_description'] }}</textarea></label>
<input type="hidden" name="blocks[0][type]" value="text"><label>Heading<input name="blocks[0][heading]" maxlength="200" value="{{ $draft['blocks'][0]['heading'] }}"></label><label>Body<textarea name="blocks[0][text]" maxlength="5000" rows="12">{{ $draft['blocks'][0]['text'] }}</textarea></label>
<button class="button" name="action" value="draft">Save as a new draft</button></form></section>
@endsection
