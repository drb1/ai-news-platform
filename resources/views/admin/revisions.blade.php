@extends('admin.layout')
@section('title','Article revisions')
@section('content')
<h1>Revision history</h1><p>{{ $article->title }}</p><a href="{{ route('admin.edit',$article) }}">Back to editor</a>
@foreach($revisions as $version)
<section class="card cms-panel"><h2>Revision {{ $version->revision }} · {{ $version->created_at }}</h2><p>{{ $version->actor?->name??'System / baseline' }}</p><details><summary>{{ $version->snapshot['title'] }}</summary><p class="preserve">{{ \App\Editorial\ArticleText::plain($version->snapshot['body'],$version->snapshot['body_format']??'plain') }}</p></details>
@if(app(\App\Editorial\Access::class)->publisher() && $version->revision!==$article->revision)
<form method="post" action="{{ route('admin.restoreRevision',[$article,$version]) }}" onsubmit="return confirm('Restore as a new draft? This will unpublish the current article until you approve and republish it.')">@csrf<input type="hidden" name="revision" value="{{ $article->revision }}"><button class="button secondary">Restore as draft</button></form>
@endif
</section>
@endforeach
{{ $revisions->links() }}
@endsection