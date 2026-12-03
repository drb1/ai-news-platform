@extends('admin.layout')
@section('title','Comment moderation')
@section('content')
<h1>Comment moderation</h1>
@forelse($comments as $comment)
<section class="card"><strong>{{ $comment->reader->name }} · {{ $comment->status }}</strong><p>{{ $comment->article->title }}</p><p>{{ $comment->body }}</p>
@if($comment->ai_screen)
<p><b>AI screening:</b> {{ $comment->ai_screen['flagged']?'Flagged for review':'No model flag' }} @if($comment->ai_screen['possible_link_spam']??false) · Possible link spam @endif</p>
<p>{{ implode(', ',$comment->ai_screen['categories']??[]) }}</p>
@elseif($comment->status==='pending')
<form method="post" action="{{ route('reader.screen',$comment) }}">@csrf<button class="button secondary">AI screen</button></form>
@endif
<form method="post" action="{{ route('reader.decide',$comment) }}">@csrf<button class="button" name="status" value="approved">Approve</button> <button class="button secondary" name="status" value="rejected">Reject</button></form>
</section>
@empty
<p>No comments yet.</p>
@endforelse
{{ $comments->links() }}
@endsection