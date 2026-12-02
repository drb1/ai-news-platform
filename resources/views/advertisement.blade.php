@php($banner=in_array($placement,app(\App\Themes\Design::class)->current()['slots'],true)?\App\Models\Advertisement::visible()->where('placement',$placement)->with('media')->latest('id')->first():null)
@if($banner)<aside class="ad-banner"><small>Advertisement</small><a href="{{ $banner->destination }}" rel="sponsored noopener noreferrer" target="_blank"><img src="{{ route('advertisement.image',$banner) }}" alt="{{ $banner->media->alt_text ?: $banner->name }}" loading="lazy"></a></aside>@endif

@if(!$banner && in_array($placement,app(\App\Themes\Design::class)->current()['slots'],true) && \App\Editorial\DemoNews::allowed() && request()->attributes->get('demo.has_articles'))
<aside class="demo-ad"><small>DEMO ADVERTISEMENT</small><strong>Advertise with us</strong><span>Sample banner placement · no advertiser</span></aside>
@endif
