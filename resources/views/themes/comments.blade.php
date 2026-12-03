<section class="reader-community" id="comments">
<h2>{{ \App\Themes\Edition::say('प्रतिक्रिया','Comments') }}</h2>
<p data-discussion-status role="status"></p>
@if(session('reader_rate_notice'))<p class="notice" role="alert">{{ session('reader_rate_notice') }}</p>@endif
@if(session('reader_notice'))<p class="notice" role="status">{{ session('reader_notice') }}</p>@endif
@if($errors->any())<p class="notice" role="alert">{{ $errors->first() }}</p>@endif
@auth('reader')
<div class="discussion-account"><strong>{{ auth('reader')->user()->name }}</strong><form method="post" action="{{ route('reader.logout',[],false) }}">@csrf<input type="hidden" name="return" value="{{ request()->getPathInfo() }}"><button class="button secondary">{{ \App\Themes\Edition::say('लगआउट','Sign out') }}</button></form></div>
<div class="discussion-compose">@include('themes.comment-avatar',['reader'=>auth('reader')->user()])
<form method="post" action="{{ route('reader.comment',$article,false) }}" data-captcha-action="comment" class="comment-form">@csrf<input type="hidden" name="edition" value="{{ \App\Themes\Edition::english()?'en':'ne' }}">
<label><span class="sr-only">{{ \App\Themes\Edition::say('प्रतिक्रिया लेख्नुहोस्','Write a comment') }}</span><textarea name="body" required minlength="2" maxlength="1500" rows="3" placeholder="{{ \App\Themes\Edition::say('प्रतिक्रिया लेख्नुहोस्','Write a comment…') }}">{{ !old('parent_id')?old('body',''):'' }}</textarea></label>
<button class="button">{{ \App\Themes\Edition::say('पठाउनुहोस्','Post comment') }}</button></form></div>
@else
<a class="button" data-reader-login href="{{ route('reader.login',['return'=>request()->getPathInfo()]) }}">{{ \App\Themes\Edition::say('प्रतिक्रियाका लागि लगइन','Sign in to comment') }}</a>
@endauth
@forelse($comments as $comment)
@include('themes.comment-node',['depth'=>1])
@empty
<p>{{ \App\Themes\Edition::say('अहिलेसम्म प्रतिक्रिया छैन।','No approved comments yet.') }}</p>
@endforelse
@guest('reader')@include('themes.reader-modal')@endguest
<script src="/js/comment-discussion.js?v=1" defer></script>
</section>