@php
    $isShort=!empty($short);
    $shortId=$isShort && is_string($item->youtube_id) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$item->youtube_id)?$item->youtube_id:null;
@endphp
<article class="story {{ !empty($lead)?'lead':'' }} {{ !empty($programme)?'programme-card':'' }} {{ $isShort?'short-card':'' }} {{ !empty($listing)?'listing-card':'' }}" data-reveal>
    @if($isShort)
        <div class="short-media" data-short-media>
            <button type="button" class="story-image short-trigger" data-short-id="{{ $shortId??'' }}" aria-label="Play {{ $item->title }}">
                @if($item->image_path)
                    <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy">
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
        <a class="story-image" href="{{ route('article',$item->slug) }}" aria-label="{{ $item->title }}">
            @if($item->image_path)
                <img src="{{ route('article.image',$item->slug) }}" alt="" loading="lazy">
            @else
                <div class="image-placeholder">{{ mb_substr($d['name'],0,3) }}</div>
            @endif
            @if($item->youtube_id || ($item->is_demo && $item->demo_media_type))
                <span class="play-indicator" aria-label="{{ $item->youtube_id?'Video':'Demo thumbnail' }}">▶</span>
            @endif
        </a>
    @endif
    <div class="story-content">
        <span class="eyebrow">{{ $item->category->name_ne }}</span>
        <h2>
            @if($isShort)
                <button type="button" class="short-title-trigger">{{ $item->title }}</button>
            @else
                <a href="{{ route('article',$item->slug) }}">{{ $item->title }}</a>
            @endif
        </h2>
        @if(!empty($excerpt))
            <p>{{ \Illuminate\Support\Str::limit(\App\Editorial\ArticleText::plain($item->body,$item->body_format??'plain'),220) }}</p>
        @endif
        <div class="story-meta">
            <time datetime="{{ $item->published_at->toAtomString() }}">{{ $item->published_at->format('d M Y') }}</time>
            <span class="story-author">{{ $item->byline() }}</span>
        </div>
        @if($item->is_demo && $item->demo_media_type && !$shortId)
            <span class="watch-link">Demo thumbnail · no video</span>
        @elseif($item->youtube_id && !$isShort)
            <a class="watch-link" href="{{ route('article',$item->slug) }}">▶ भिडियो हेर्नुहोस्</a>
        @endif
    </div>
</article>
