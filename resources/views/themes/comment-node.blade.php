<article class="discussion-node" id="comment-{{ $comment->id }}">
@include('themes.comment-avatar',['reader'=>$comment->reader])
<div class="discussion-content">
<div class="discussion-bubble"><strong>{{ $comment->reader->name }}</strong><p>{{ $comment->body }}</p></div>
<div class="discussion-actions">
<time datetime="{{ $comment->created_at->toIso8601String() }}">{{ \App\Themes\Edition::date($comment->created_at,false,true) }}</time>
@auth('reader')
@php($reaction=$comment->reactions->first()?->reaction)
<form method="post" action="{{ route('reader.reaction',[$article,$comment],false) }}" data-comment-reaction>@csrf
<button type="submit" name="reaction" value="like" aria-pressed="{{ $reaction==='like'?'true':'false' }}">👍 {{ \App\Themes\Edition::say('मनपर्‍यो','Like') }} <span data-like-count>{{ $comment->likes_count }}</span></button>
<button type="submit" name="reaction" value="dislike" aria-pressed="{{ $reaction==='dislike'?'true':'false' }}">👎 {{ \App\Themes\Edition::say('मन परेन','Dislike') }} <span data-dislike-count>{{ $comment->dislikes_count }}</span></button>
</form>
@else
<a data-reader-login href="{{ route('reader.login',['return'=>request()->getPathInfo()]) }}">👍 {{ $comment->likes_count }} · 👎 {{ $comment->dislikes_count }}</a>
@endauth
</div>
@auth('reader')
@if($depth<\App\Models\ReaderComment::MAX_DEPTH)
<details class="discussion-reply" @if((string)old('parent_id')===(string)$comment->id) open @endif><summary>{{ \App\Themes\Edition::say('जवाफ','Reply') }}</summary><form method="post" action="{{ route('reader.comment',$article,false) }}" data-captcha-action="comment" class="comment-form">@csrf<input type="hidden" name="edition" value="{{ \App\Themes\Edition::english()?'en':'ne' }}"><input type="hidden" name="parent_id" value="{{ $comment->id }}"><label><span class="sr-only">{{ \App\Themes\Edition::say('जवाफ','Reply') }}</span><textarea name="body" required minlength="2" maxlength="1500" rows="2" placeholder="{{ \App\Themes\Edition::say('जवाफ लेख्नुहोस्','Write a reply…') }}">{{ (string)old('parent_id')===(string)$comment->id?old('body',''):'' }}</textarea></label><button class="button">{{ \App\Themes\Edition::say('पठाउनुहोस्','Post reply') }}</button></form></details>
@endif
@endauth
@if($comment->replies->isNotEmpty())
<details class="discussion-children" open><summary>{{ $comment->replies->count() }} {{ \App\Themes\Edition::say('जवाफ','replies') }}</summary>
@foreach($comment->replies as $child)
@include('themes.comment-node',['comment'=>$child,'depth'=>$depth+1])
@endforeach
</details>
@endif
</div></article>