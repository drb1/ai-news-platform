@if(is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$videoId))
    <div class="homepage-video">
        <div class="hero-video-toolbar"><a class="hero-youtube-link" href="https://www.youtube.com/watch?v={{ $videoId }}" target="_blank" rel="noopener noreferrer" aria-label="{{ \App\Themes\Edition::say('युट्युबमा हेर्नुहोस्','Open on YouTube (new tab)') }}" title="{{ \App\Themes\Edition::say('युट्युबमा हेर्नुहोस्','Open on YouTube (new tab)') }}"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 5h6v6M19 5l-9 9"/><path d="M10 5H6a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4"/></svg><span>{{ \App\Themes\Edition::say('युट्युबमा हेर्नुहोस्','Watch on YouTube') }}</span></a></div>
        <div class="hero-video-frame" data-hero-video>
            <iframe id="homepage-youtube" title="Featured video" data-video-src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?autoplay=0&amp;mute=1&amp;controls=0&amp;playsinline=1&amp;loop=1&amp;playlist={{ $videoId }}&amp;rel=0&amp;enablejsapi=1" src="about:blank" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>

            <div class="hero-overlay-controls" hidden>
                <button class="hero-play" type="button" aria-label="Play video" title="Play video"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path class="icon-play" d="M8 5l12 7-12 7z"/><path class="icon-pause" d="M7 5h4v14H7zm6 0h4v14h-4z" hidden/></svg></button>
                <button class="hero-sound" type="button" aria-label="Unmute video" aria-pressed="false" title="Unmute video"><svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9v6h4l5 4V5L7 9H3z"/><g class="icon-muted"><path d="m16 9 5 6m0-6-5 6"/></g><g class="icon-audible" hidden><path d="M16 9a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12"/></g></svg></button>
            </div>
            <span class="hero-video-status" role="status" hidden></span>
            <noscript><a href="https://www.youtube.com/watch?v={{ $videoId }}" target="_blank" rel="noopener noreferrer">Play featured video</a></noscript>
        </div>
    </div>
@else
    <div class="hero-video-frame empty-video">
        <span class="empty-video-icon" aria-hidden="true">▶</span><strong>{{ \App\Themes\Edition::say('विशेष भिडियो','Featured video') }}</strong><span>{{ \App\Themes\Edition::say('भिडियो चाँडै आउँदैछ','Video coming soon') }}</span>
    </div>
@endif
