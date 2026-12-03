<section class="reader-community" id="comments">
<h2>{{ \App\Themes\Edition::say('प्रतिक्रिया','Comments') }}</h2>
@if(session('reader_notice'))
<p class="notice" role="status">{{ session('reader_notice') }}</p>
@endif
@if($errors->any())
<p class="notice" role="alert">{{ $errors->first() }}</p>
@endif
@if(auth('reader')->check())
<p>{{ \App\Themes\Edition::say('लगइन भएको खाता:','Signed in as:') }} <strong>{{ auth('reader')->user()->name }}</strong></p><form method="post" action="{{ route('reader.logout',[],false) }}">@csrf<input type="hidden" name="return" value="{{ request()->getPathInfo() }}"><button class="button secondary">{{ \App\Themes\Edition::say('लगआउट','Sign out') }}</button></form>
<form method="post" action="{{ route('reader.comment',$article) }}" data-captcha-action="comment" class="comment-form">@csrf
<label>{{ \App\Themes\Edition::say('प्रतिक्रिया लेख्नुहोस्','Write a comment') }}<textarea name="body" required maxlength="1500" rows="4"></textarea></label>
<button class="button">{{ \App\Themes\Edition::say('पठाउनुहोस्','Post comment') }}</button>
<small>{{ \App\Themes\Edition::say('प्रकाशनअघि प्रतिक्रिया समीक्षा गरिन्छ।','Comments are reviewed before publication.') }}</small></form>
@else
<a class="button" data-reader-login href="{{ route('reader.login',['return'=>request()->getPathInfo()]) }}">{{ \App\Themes\Edition::say('प्रतिक्रियाका लागि लगइन','Sign in to comment') }}</a>
@endif
@forelse($comments as $comment)
<article class="comment-entry"><strong>{{ $comment->reader->name }}</strong><small>{{ \App\Themes\Edition::date($comment->created_at) }}</small><p>{{ $comment->body }}</p>
@if(auth('reader')->check())
<details><summary>{{ \App\Themes\Edition::say('जवाफ','Reply') }}</summary><form method="post" action="{{ route('reader.comment',$article) }}" data-captcha-action="comment" class="comment-form">@csrf<input type="hidden" name="parent_id" value="{{ $comment->id }}"><label>{{ \App\Themes\Edition::say('जवाफ','Reply') }}<textarea name="body" required maxlength="1500" rows="3"></textarea></label><button class="button">{{ \App\Themes\Edition::say('पठाउनुहोस्','Post reply') }}</button></form></details>
@endif
@foreach($comment->replies as $reply)
<div class="comment-reply"><strong>{{ $reply->reader->name }}</strong><small>{{ \App\Themes\Edition::date($reply->created_at) }}</small><p>{{ $reply->body }}</p></div>
@endforeach
</article>
@empty
<p>{{ \App\Themes\Edition::say('अहिलेसम्म प्रतिक्रिया छैन।','No approved comments yet.') }}</p>
@endforelse
@guest('reader')
@include('themes.reader-modal')
@endguest
</section>