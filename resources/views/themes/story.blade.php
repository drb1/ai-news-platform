<article class="story {{ !empty($lead)?'lead':'' }} {{ !empty($programme)?'programme-card':'' }}">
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
    <div class="story-content">
        <span class="eyebrow">{{ $item->category->name_ne }}</span>
        <h2><a href="{{ route('article',$item->slug) }}">{{ $item->title }}</a></h2>
        @if(!empty($excerpt))
            <p>{{ \Illuminate\Support\Str::limit(\App\Editorial\ArticleText::plain($item->body,$item->body_format??'plain'),220) }}</p>
        @endif
        <time datetime="{{ $item->published_at->toAtomString() }}">{{ $item->published_at->format('d M Y') }}</time>
        @if($item->is_demo && $item->demo_media_type)
            <span class="watch-link">Demo thumbnail · no video</span>
        @elseif($item->youtube_id)
            <a class="watch-link" href="{{ route('article',$item->slug) }}">▶ भिडियो हेर्नुहोस्</a>
        @endif
    </div>
</article>