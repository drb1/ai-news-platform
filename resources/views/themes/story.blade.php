@php
    $isShort=!empty($short);
    $storyTitle=$isShort && !$item->hasEdition(\App\Themes\Edition::english())?$item->title:\App\Themes\Edition::title($item);
    $shortId=$isShort && is_string($item->youtube_id) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$item->youtube_id)?$item->youtube_id:null;
@endphp
<article @if($isShort) id="short-{{ $item->id }}" @endif class="story {{ !empty($lead)?'lead':'' }} {{ !empty($programme)?'programme-card':'' }} {{ $isShort?'short-card':'' }} {{ !empty($listing)?'listing-card':'' }}" data-reveal>
    @if($isShort)
        <div class="short-media" data-short-media>
            <button type="button" class="story-image short-trigger" data-short-id="{{ $shortId??'' }}" aria-label="Play {{ $storyTitle }}">
                @if($item->image_path)
                    <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy">
                @elseif(!empty($d['recovery_placeholder_asset_id']))
                    <img src="{{ route('article.placeholder') }}" alt="{{ \App\Themes\Edition::say('प्रतीकात्मक तस्बिर','Placeholder image') }}" loading="lazy">
                @else
                    <span class="image-placeholder">{{ mb_substr($d['name'],0,3) }}</span>
                @endif
                <span class="play-indicator" aria-hidden="true">▶</span>
            </button>
            <div class="short-inline-player" hidden></div>
            <button type="button" class="short-close" aria-label="Close video" hidden>×</button>
            <span class="short-message" role="status" hidden></span>
            @if($shortId)
                <noscript><a href="https://www.youtube.com/watch?v={{ $shortId }}">Play video</a></noscript>
            @endif
        </div>
    @else
        <a class="story-image" href="{{ \App\Themes\Edition::route('article',$item) }}" aria-label="{{ $storyTitle }}">
            @if($item->image_path)
                <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy">
            @elseif(!empty($d['recovery_placeholder_asset_id']))
                    <img src="{{ route('article.placeholder') }}" alt="{{ \App\Themes\Edition::say('प्रतीकात्मक तस्बिर','Placeholder image') }}" loading="lazy">
                @else
                <div class="image-placeholder">{{ mb_substr($d['name'],0,3) }}</div>
            @endif
            @if($item->youtube_id || ($item->is_demo && $item->demo_media_type))
                <span class="play-indicator" aria-label="{{ $item->youtube_id?'Video':'Demo thumbnail' }}">▶</span>
            @endif
        </a>
    @endif
    <div class="story-content">
        <span class="eyebrow">{{ \App\Themes\Edition::category($item->category) }}</span>@if($item->image_credit==='AI-generated illustration') <span class="story-meta">{{ \App\Themes\Edition::say('एआईद्वारा सिर्जित चित्र','AI illustration') }}</span>@endif
        <h2>
            @if($isShort)
                <button type="button" class="short-title-trigger">{{ $storyTitle }}</button>
            @else
                <a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ $storyTitle }}</a>
            @endif
        </h2>
        @if(!empty($excerpt))
            <p>{{ \Illuminate\Support\Str::limit(\App\Themes\Edition::body($item),220) }}</p>
        @endif
        <div class="story-meta">
            <time datetime="{{ $item->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($item->published_at) }}</time>
            <span class="story-author">{{ $item->byline() }}</span>
        </div>
        @if($item->is_demo && $item->demo_media_type && !$shortId)
            <span class="watch-link">{{ \App\Themes\Edition::say('नमुना तस्बिर · भिडियो छैन','Demo thumbnail · no video') }}</span>
        @elseif($item->youtube_id && !$isShort)
            <a class="watch-link" href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::say('▶ भिडियो हेर्नुहोस्','▶ Watch video') }}</a>
        @endif
    </div>
</article>
