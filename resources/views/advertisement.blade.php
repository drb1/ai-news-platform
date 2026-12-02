@php
    $adDesign=app(\App\Themes\Design::class)->current();
    $enabled=in_array($placement,str_starts_with($placement,'category_')?$adDesign['category_slots']:$adDesign['slots'],true);
    $banner=$enabled?\App\Models\Advertisement::visible()->where('placement',$placement)->with('media')->latest('id')->first():null;
    $demo=false;
    if(!$banner && $enabled && \App\Editorial\DemoNews::allowed()){
        if(!request()->attributes->has('demo.has_articles'))request()->attributes->set('demo.has_articles',\App\Models\Article::visible()->where('is_demo',true)->exists());
        $demo=(bool)request()->attributes->get('demo.has_articles');
    }
    $adNumber=(int)preg_replace('/[^0-9]/','',$placement);
@endphp
@if($banner)
    <aside class="ad-banner lead-ad" data-ad-slot="{{ $placement }}"><small>{{ \App\Themes\Edition::say('विज्ञापन','Advertisement') }}</small><a href="{{ $banner->destination }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ route('advertisement.image',$banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" loading="lazy"></a></aside>
@elseif($demo && $enabled)
    <aside class="demo-ad lead-ad demo-ad-{{ ($adNumber+(str_ends_with($placement,'_extra')?1:0))%4 }}" data-ad-slot="{{ $placement }}">
        <div class="demo-ad-brand">LNN <span>MEDIA</span></div><div class="demo-ad-copy"><small>DEMO ADVERTISEMENT</small><strong>{{ $adNumber%2===0?'Connect with the Nepali community':'Your brand. Our community.' }}</strong></div><span class="demo-ad-tag">Sample placement</span>
    </aside>
@endif