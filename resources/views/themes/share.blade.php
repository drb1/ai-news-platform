<div class="article-share" data-share-url="{{ $shareUrl }}" data-share-title="{{ $headline }}" data-count-url="{{ route('reader.share',$article) }}">
    @php
    $simulated=$article->is_demo && \App\Editorial\DemoNews::allowed();
    $displayCount=$simulated?100+min(288,max(0,(int)floor($article->published_at->diffInMinutes(now(),false)/5))):$article->share_actions;
@endphp
<strong><span data-share-count>{{ $displayCount }}</span> {{ \App\Themes\Edition::say('सेयर','share actions') }} @if($simulated)<small>· Demo simulation</small>@endif</strong>
    <div class="share-actions">
        <a class="share-button share-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on Facebook" title="Facebook"><svg viewBox="0 0 24 24" width="19" height="19" fill="currentColor" aria-hidden="true"><path d="M14 21v-8h3l.5-3H14V8c0-1 .3-1.5 1.7-1.5h2V3.8a21 21 0 0 0-2.6-.2c-2.7 0-4.6 1.7-4.6 4.7V10H8v3h2.5v8z"/></svg></a>
        <a class="share-button share-whatsapp" href="https://wa.me/?text={{ rawurlencode($headline.' '.$shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on WhatsApp" title="WhatsApp"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M20 11.7a8 8 0 0 1-11.8 7L4 20l1.2-4A8 8 0 1 1 20 11.7Z"/><path d="m9 8-1 1c.5 3.5 3 6 6.5 6.5l1-1-2-1.5-1 1c-1.5-.7-2.8-2-3.5-3.5l1-1Z"/></svg></a>
        <a class="share-button" href="https://twitter.com/intent/tweet?url={{ rawurlencode($shareUrl) }}&amp;text={{ rawurlencode($headline) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on X" title="X"><svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M4 3h4.5l5 6.6L19 3h2l-6.6 7.8L21 21h-4.5L11 13.5 4.6 21H2.5l7.6-8.9L4 3Zm3 1.5 10.3 15h1.5L8.5 4.5Z"/></svg></a>
        <a class="share-button" href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" aria-label="Share on LinkedIn" title="LinkedIn"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M4 9h3v11H4zM5.5 4a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 0 0 0-3.6ZM10 9h3v1.5c.7-1 1.8-1.7 3.4-1.7 3.2 0 3.6 2 3.6 4.8V20h-3v-6c0-1.5-.3-2.5-1.8-2.5S13 12.7 13 14v6h-3z"/></svg></a>
        <button type="button" class="share-button" data-copy-share aria-label="Copy link" title="Copy link" hidden><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg></button>
        <button type="button" class="share-button" data-native-share aria-label="Share" title="Share" hidden>↗</button>
    </div>
    <span class="share-status" role="status" aria-live="polite"></span>
</div>