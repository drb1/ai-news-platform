@extends('admin.layout')
@section('title','Comment moderation')
@section('content')
<h1>Comment moderation</h1><p class="muted">Clean AI-screened comments publish automatically. Flagged, link-spam and unavailable screening results stay in the review queue; owners and editors receive email notices.</p>
<section class="card"><div class="cms-fields">@foreach(['pending'=>'Needs review','approved'=>'Published','rejected'=>'Rejected','all'=>'All comments'] as $key=>$label)<a class="button {{ $status===$key?'':'secondary' }}" href="{{ route('reader.moderate',['status'=>$key]) }}">{{ $label }} ({{ $counts[$key] }})</a>@endforeach</div>
<form method="get" action="{{ route('reader.moderate') }}" class="cms-filters"><input type="hidden" name="status" value="{{ $status }}"><label>Search comments, readers or articles<input name="q" value="{{ $search }}"></label><button class="button">Search</button></form></section>
@forelse($comments as $comment)
<section class="card"><strong>{{ $comment->reader->name }} · {{ ucfirst($comment->status) }}</strong><p><a href="{{ route('admin.edit',$comment->article) }}">{{ $comment->article->title }}</a> · {{ $comment->created_at }} @if($comment->parent_id) · Reply to #{{ $comment->parent_id }} @endif</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $comment->body }}</p><small>👍 {{ $comment->likes_count }} · 👎 {{ $comment->dislikes_count }}</small>
@if($comment->legacy_id)
<p><b>WordPress import:</b> Original comment #{{ $comment->legacy_id }}. Review manually before publishing.</p>
@elseif(($comment->ai_screen['flagged']??false)||($comment->ai_screen['possible_link_spam']??false))<p><b>AI screening:</b> Flagged for review @if($comment->ai_screen['possible_link_spam']??false) · Possible link spam @endif</p><p>{{ implode(', ',$comment->ai_screen['categories']??[]) }}</p>@elseif($comment->status==='pending'&&!$comment->ai_screen)<p>Screening pending or unavailable · {{ $comment->screen_attempts }} attempts</p>@endif
@if($comment->status==='pending'&&!$comment->legacy_id)<p class="muted">Email: {{ $comment->review_notified_at?'Sent '.$comment->review_notified_at:'Not yet sent' }}</p><form method="post" action="{{ route('reader.screen',$comment) }}">@csrf<button class="button secondary">Retry AI screening</button></form>@endif
<form method="post" action="{{ route('reader.decide',$comment) }}">@csrf<button class="button" name="status" value="approved">Approve</button> <button class="button secondary" name="status" value="rejected">Reject</button> <button class="button secondary" name="status" value="pending">Return to review</button></form>
</section>
@empty<p>No comments in this queue.</p>@endforelse
{{ $comments->links() }}
@endsection