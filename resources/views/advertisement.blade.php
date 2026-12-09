@if(\App\Editorial\HomepageFragmentCache::capturing())
{!! \App\Editorial\HomepageFragmentCache::adSlot($placement) !!}
@else
@php
    $adDesign=app(\App\Themes\Design::class)->current();
    $square=in_array($placement,\App\Themes\Design::SQUARE_SLOTS,true);
    $enabled=in_array($placement,$square?$adDesign['square_slots']:(in_array($placement,\App\Themes\Design::READER_SLOTS,true)?$adDesign['reader_slots']:(str_starts_with($placement,'category_')?$adDesign['category_slots']:$adDesign['slots'])),true);
    $banner=$enabled?app(\App\Editorial\PublicAdvertisements::class)->banner($placement,$adDesign):null;
    $demo=false;
    if(!$banner && $enabled && \App\Editorial\DemoNews::allowed()){
        if(!request()->attributes->has('demo.has_articles'))request()->attributes->set('demo.has_articles',\App\Models\Article::visible()->where('is_demo',true)->exists());
        $demo=(bool)request()->attributes->get('demo.has_articles');
    }
    $adNumber=(int)preg_replace('/[^0-9]/','',$placement);
@endphp
@if($banner && $banner->media)
    @php
        $adImage=\App\Editorial\AdImageDelivery::presentation($banner->media);
        $adSources=implode(', ',array_map(fn($w,$actual)=>route('advertisement.image',['advertisement'=>$banner->id,'w'=>$w]).' '.$actual.'w',array_keys($adImage['variants']),array_values($adImage['variants'])));
    @endphp
    <aside class="ad-banner lead-ad {{ $square?'square-ad':'' }}" data-ad-slot="{{ $placement }}" aria-label="{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}" data-impression-url="{{ route('metrics.impression',$banner) }}"><span class="sr-only">{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}</span><a href="{{ route('metrics.click',$banner) }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ route('advertisement.image',$banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" @if($adImage['dimensions']) width="{{ $adImage['dimensions'][0] }}" height="{{ $adImage['dimensions'][1] }}" style="--ad-ratio:{{ $adImage['dimensions'][0] }}/{{ $adImage['dimensions'][1] }}" @endif @if($adSources) srcset="{{ $adSources }}" sizes="{{ $square?'(max-width: 340px) 90vw, 300px':'(max-width: 767px) 94vw, (max-width: 1240px) 96vw, 1208px' }}" @endif loading="lazy" decoding="async" fetchpriority="low"></a></aside>
@elseif($demo && $enabled)
    <aside class="demo-ad lead-ad {{ $square?'square-ad':'' }} demo-ad-{{ ($adNumber+(str_ends_with($placement,'_extra')?1:0))%4 }}" data-ad-slot="{{ $placement }}" @if($square) style="aspect-ratio:1;min-height:0" @endif>
        <div class="demo-ad-brand">LNN <span>MEDIA</span></div><div class="demo-ad-copy"><small>DEMO ADVERTISEMENT</small><strong>{{ $adNumber%2===0?'Connect with the Nepali community':'Your brand. Our community.' }}</strong></div>
    </aside>
@endif
@endif
