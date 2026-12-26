@if(\App\Editorial\HomepageFragmentCache::capturing())
{!! \App\Editorial\HomepageFragmentCache::adSlot($placement) !!}
@else
@php
    $adDesign=app(\App\Themes\Design::class)->current();
    $square=in_array($placement,\App\Themes\Design::SQUARE_SLOTS,true);
    $vertical=in_array($placement,\App\Themes\Design::VERTICAL_SLOTS,true);
    $adService=app(\App\Editorial\PublicAdvertisements::class);
    $enabled=in_array($placement,$adService->enabledSlots($adDesign),true);
    $banners=$enabled?$adService->banners($placement,$adDesign):collect();
    $demo=false;
    if($banners->isEmpty() && $enabled && \App\Editorial\DemoNews::allowed()){
        if(!request()->attributes->has('demo.has_articles'))request()->attributes->set('demo.has_articles',\App\Models\Article::visible()->where('is_demo',true)->exists());
        $demo=(bool)request()->attributes->get('demo.has_articles');
    }
    $adNumber=(int)preg_replace('/[^0-9]/','',$placement);
@endphp
@forelse($banners as $banner)
    @php
        $videoMime=$banner->media->videoMime();
        $articleLayout=$placement==='article_top'||in_array($placement,\App\Themes\Design::ARTICLE_VERTICAL_SLOTS,true);
        $adImage=$articleLayout?\App\Editorial\AdCreative::articlePresentation($banner->media):($videoMime?['dimensions'=>null,'variants'=>[]]:\App\Editorial\AdImageDelivery::presentation($banner->media));
        $layoutRatio=$articleLayout?\App\Editorial\AdCreative::layoutRatio($adImage['dimensions'],$placement):null;
        $adSources=implode(', ',array_map(fn($w,$actual)=>\App\Editorial\CommercialMedia::url($banner,(int)$w).' '.$actual.'w',array_keys($adImage['variants']),array_values($adImage['variants'])));
    @endphp
    <aside class="ad-banner lead-ad {{ $square?'square-ad':'' }}{{ $vertical?' vertical-ad':'' }}{{ $videoMime?' video-ad':'' }}" data-ad-slot="{{ $placement }}" @if($articleLayout) data-ad-layout-ratio="{{ $layoutRatio }}" @endif aria-label="{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}" @unless(app(\App\Themes\Design::class)->preview()) data-impression-url="{{ route('metrics.impression',$banner) }}" data-click-url="{{ route('metrics.click.record',$banner) }}" @endunless>
    @if($videoMime)
        <a href="{{ $banner->destination }}" rel="sponsored noopener noreferrer" target="_blank" aria-label="{{ $banner->media->alt_text ?: $banner->name }}">
            <video data-ad-video autoplay muted playsinline loop preload="none" aria-hidden="true" @if($adImage['dimensions']) width="{{ $adImage['dimensions'][0] }}" height="{{ $adImage['dimensions'][1] }}" style="--ad-ratio:{{ $adImage['dimensions'][0] }}/{{ $adImage['dimensions'][1] }}" @endif data-ad-src="{{ \App\Editorial\CommercialMedia::url($banner) }}"></video>
            <span data-ad-video-fallback hidden>{{ $banner->media->alt_text ?: $banner->name }}</span>
        </a>
        <button type="button" data-ad-video-play hidden>{{ \App\Themes\Edition::say('भिडियो हेर्नुहोस्','Play video ad') }}</button>
    @else
        <a href="{{ $banner->destination }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ \App\Editorial\CommercialMedia::url($banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" @if($adImage['dimensions']) width="{{ $adImage['dimensions'][0] }}" height="{{ $adImage['dimensions'][1] }}" style="--ad-ratio:{{ $adImage['dimensions'][0] }}/{{ $adImage['dimensions'][1] }}" @endif @if($adSources) srcset="{{ $adSources }}" sizes="{{ ($square||$vertical)?'(max-width: 340px) 90vw, 300px':'(max-width: 767px) 94vw, (max-width: 1240px) 96vw, 1208px' }}" @endif loading="lazy" decoding="async" fetchpriority="low"></a>
    @endif
    </aside>
@empty
@if($demo && $enabled && !$vertical)
    <aside class="demo-ad lead-ad {{ $square?'square-ad':'' }} demo-ad-{{ ($adNumber+(str_ends_with($placement,'_extra')?1:0))%4 }}" data-ad-slot="{{ $placement }}" @if($square) style="min-height:0" @endif>
        <div class="demo-ad-brand">LNN <span>MEDIA</span></div><div class="demo-ad-copy"><small>DEMO ADVERTISEMENT</small><strong>{{ $adNumber%2===0?'Connect with the Nepali community':'Your brand. Our community.' }}</strong></div>
    </aside>
@endif
@endforelse
@endif
