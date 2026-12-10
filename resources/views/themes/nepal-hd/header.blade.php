@php
    $nnhMenu=$design->menu($d)->reject(fn($cat)=>in_array($cat->slug,array_merge(array_keys(\App\Themes\NepalHd::PROVINCES),['shorts','demo-shorts']),true));
@endphp
<a class="sr-only nnh-skip" href="#nnh-content">{{ $en?'Skip to content':'समाचारमा जानुहोस्' }}</a>
<div class="nnh-topbar"><div class="wrap nnh-top-inner">
    <a class="nnh-brand" href="{{ \App\Themes\Edition::route('home') }}" aria-label="{{ $d['name'] }}">
        @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $d['name'] }}">@else<strong>{{ $d['name'] }}</strong>@endif
    </a>
    <form class="nnh-search" role="search" action="{{ \App\Themes\Edition::route('search') }}" method="get"><label for="nnh-search" class="sr-only">{{ $en?'Search news':'समाचार खोज्नुहोस्' }}</label><input id="nnh-search" type="search" name="q" maxlength="100" required placeholder="{{ $en?'Search news...':'समाचार खोज्नुहोस्...' }}" value="{{ is_string(request()->query('q'))?request()->query('q'):'' }}"><button type="submit" aria-label="{{ $en?'Search':'खोज्नुहोस्' }}">⌕</button></form>
    <div class="nnh-actions"><button type="button" class="reader-theme-toggle" aria-label="Switch colour theme" hidden>☀</button>@if(!empty($d['nepal_hd_live_url']))<a class="nnh-signin nnh-live" href="{{ $d['nepal_hd_live_url'] }}" rel="noopener noreferrer">▣ {{ $en?'Live TV':'लाईभ' }}</a>@endif @if(!empty($d['nepal_hd_epaper_url']))<a class="nnh-signin nnh-epaper" href="{{ $d['nepal_hd_epaper_url'] }}" rel="noopener noreferrer">▤ E-paper</a>@endif @include('themes.language-switch')<a class="nnh-signin" href="{{ route('reader.login') }}">{{ $en?'Reader account':'पाठक खाता' }}</a></div>
</div></div>
<div class="nnh-navline"><div class="wrap nnh-nav-inner">
    @if($d['show_date'])<time class="nnh-date" data-nnh-clock>🇳🇵 {{ now()->setTimezone('Asia/Kathmandu')->format('j M Y, H:i') }}</time>@endif
    <nav class="nnh-nav" aria-label="{{ $en?'Main navigation':'मुख्य मेनु' }}">
        <button type="button" class="nnh-menu-toggle" aria-controls="nnh-menu" aria-expanded="false" aria-label="{{ $en?'Open menu':'मेनु खोल्नुहोस्' }}" hidden>☰</button>
        <div id="nnh-menu" class="nnh-menu"><a href="{{ \App\Themes\Edition::route('home') }}">{{ $en?'Home':'गृहपृष्ठ' }}</a>@foreach($nnhMenu as $cat)<a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">{{ \App\Themes\Edition::category($cat) }}</a>@endforeach<a href="{{ \App\Themes\Edition::route('shorts') }}">{{ $en?'Shorts':'छोटा भिडियो' }}</a><a href="{{ route('reader.login') }}">{{ $en?'Reader account':'पाठक खाता' }}</a>@if(!empty($d['nepal_hd_live_url']))<a class="nnh-mobile-link" href="{{ $d['nepal_hd_live_url'] }}">{{ $en?'Live TV':'लाईभ' }}</a>@endif @if(!empty($d['nepal_hd_epaper_url']))<a class="nnh-mobile-link" href="{{ $d['nepal_hd_epaper_url'] }}">E-paper</a>@endif</div>
    </nav>
</div></div>
@if($nnhMenu->isNotEmpty())<div class="nnh-trending"><div class="wrap nnh-trend-inner"><strong>{{ $en?'Explore topics':'समाचार विषयहरू' }}</strong><div>@foreach($nnhMenu->take(9) as $cat)<a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">#{{ \App\Themes\Edition::category($cat) }}</a>@endforeach</div></div></div>@endif
