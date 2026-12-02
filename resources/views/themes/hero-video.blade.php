@if(is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$videoId))
    <div class="homepage-video">
        <div class="hero-video-frame" data-hero-video>
            <iframe title="Featured YouTube video" data-video-src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?autoplay=1&amp;mute=1&amp;controls=0&amp;playsinline=1&amp;loop=1&amp;playlist={{ $videoId }}&amp;rel=0" src="about:blank" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
        </div>
        <div class="hero-video-actions">
            <span>Featured video · YouTube</span>
            <button type="button" class="hero-video-toggle" hidden>Play video</button>
            <a href="https://www.youtube.com/watch?v={{ $videoId }}" rel="noopener noreferrer" target="_blank">Watch on YouTube ↗</a>
        </div>
    </div>
@else
    <div class="hero-video-frame empty-video">
        <span class="empty-video-icon" aria-hidden="true">▶</span><strong>विशेष भिडियो</strong><span>Video coming soon</span>
    </div>
@endif
