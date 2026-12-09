@php
    $adDesign=app(\App\Themes\Design::class)->current();
    $square=in_array($placement,\App\Themes\Design::SQUARE_SLOTS,true);
    $enabled=in_array($placement,$square?$adDesign['square_slots']:(in_array($placement,\App\Themes\Design::READER_SLOTS,true)?$adDesign['reader_slots']:(str_starts_with($placement,'category_')?$adDesign['category_slots']:$adDesign['slots'])),true);
    $adCacheKey='public.ads.'.app(\App\Tenancy\CurrentSite::class)->id();
    $all=request()->attributes->get($adCacheKey);
    if($all===null){$all=\App\Models\Advertisement::visible()->with('media')->latest('id')->get()->unique('placement')->keyBy('placement');request()->attributes->set($adCacheKey,$all);}
    $banner=$enabled?$all->get($placement):null;
    $demo=false;
    if(!$banner && $enabled && \App\Editorial\DemoNews::allowed()){
        if(!request()->attributes->has('demo.has_articles'))request()->attributes->set('demo.has_articles',\App\Models\Article::visible()->where('is_demo',true)->exists());
        $demo=(bool)request()->attributes->get('demo.has_articles');
    }
    $adNumber=(int)preg_replace('/[^0-9]/','',$placement);
@endphp
@if($banner)
    <aside class="ad-banner lead-ad {{ $square?'square-ad':'' }}" data-ad-slot="{{ $placement }}" aria-label="{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}" data-impression-url="{{ route('metrics.impression',$banner) }}"><span class="sr-only">{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}</span><a href="{{ route('metrics.click',$banner) }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ route('advertisement.image',$banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" loading="lazy"></a></aside>
@elseif($demo && $enabled)
    <aside class="demo-ad lead-ad {{ $square?'square-ad':'' }} demo-ad-{{ ($adNumber+(str_ends_with($placement,'_extra')?1:0))%4 }}" data-ad-slot="{{ $placement }}" @if($square) style="aspect-ratio:1;min-height:0" @endif>
        <div class="demo-ad-brand">LNN <span>MEDIA</span></div><div class="demo-ad-copy"><small>DEMO ADVERTISEMENT</small><strong>{{ $adNumber%2===0?'Connect with the Nepali community':'Your brand. Our community.' }}</strong></div>
    </aside>
@endif