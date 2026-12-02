@php
    $enabled=in_array($placement,app(\App\Themes\Design::class)->current()['slots'],true);
    $banner=$enabled?\App\Models\Advertisement::visible()->where('placement',$placement)->with('media')->latest('id')->first():null;
    $demo=request()->attributes->get('demo.has_articles',false)&&\App\Editorial\DemoNews::allowed();
    $adNumber=(int)preg_replace('/[^0-9]/','',$placement);
@endphp
@if($banner)
    <aside class="ad-banner lead-ad"><small>Advertisement</small><a href="{{ $banner->destination }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ route('advertisement.image',$banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" loading="lazy"></a></aside>
@elseif($demo && $enabled)
    <aside class="demo-ad lead-ad demo-ad-{{ ($adNumber+(str_ends_with($placement,'_extra')?1:0))%4 }}">
        <div class="demo-ad-brand">LNN <span>MEDIA</span></div><div class="demo-ad-copy"><small>DEMO ADVERTISEMENT</small><strong>{{ $adNumber%2===0?'Connect with the Nepali community':'Your brand. Our community.' }}</strong></div><span class="demo-ad-tag">Sample placement</span>
    </aside>
@endif