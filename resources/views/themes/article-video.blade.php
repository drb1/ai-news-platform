<div class="article-video">
    <div class="showcase-frame">
        <iframe src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?playsinline=1&amp;rel=0&amp;controls=1" title="{{ $videoTitle }}" loading="lazy" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
    </div>
    <a class="small-link" href="https://www.youtube.com/watch?v={{ $videoId }}" target="_blank" rel="noopener noreferrer">{{ \App\Themes\Edition::say('युट्युबमा हेर्नुहोस्','Watch on YouTube') }} ↗</a>
</div>
