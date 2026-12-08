@php($first=$videos->first())
<div class="video-showcase" data-video-showcase data-autoplay="{{ $autoplay?'1':'0' }}" data-play-label="{{ \App\Themes\Edition::say('भिडियो चलाउनुहोस्','Play video') }}">
    <div class="showcase-frame">
        <iframe data-showcase-player data-video-id="{{ $first->youtube_id }}" src="about:blank" title="{{ \App\Themes\Edition::title($first) }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
    </div>
    <div class="showcase-caption">
        <h3><a data-showcase-main-title href="{{ \App\Themes\Edition::route('article',$first) }}">{{ \App\Themes\Edition::title($first) }}</a></h3>
        <a class="small-link" data-showcase-external href="https://www.youtube.com/watch?v={{ $first->youtube_id }}" target="_blank" rel="noopener noreferrer">{{ \App\Themes\Edition::say('युट्युबमा हेर्नुहोस्','Watch on YouTube') }} ↗</a>
    </div>
    @if($videos->count()>1)
    <div class="showcase-grid">
        @foreach($videos->skip(1) as $video)
            <article class="showcase-card">
                <button type="button" class="showcase-select" data-showcase-select data-video-id="{{ $video->youtube_id }}" aria-label="{{ \App\Themes\Edition::say('भिडियो चलाउनुहोस्','Play video') }}: {{ \App\Themes\Edition::title($video) }}">
                    <img src="https://i.ytimg.com/vi/{{ $video->youtube_id }}/hqdefault.jpg" alt="" loading="lazy" decoding="async" width="480" height="360">
                    <span class="showcase-play" aria-hidden="true">▶</span>
                </button>
                <h3><a data-showcase-card-title href="{{ \App\Themes\Edition::route('article',$video) }}">{{ \App\Themes\Edition::title($video) }}</a></h3>
            </article>
        @endforeach
    </div>
    @endif
    <noscript><p>{{ \App\Themes\Edition::say('भिडियो हेर्न शीर्षक वा युट्युब लिंक खोल्नुहोस्।','Open a headline or YouTube link to watch the video.') }}</p></noscript>
</div>
