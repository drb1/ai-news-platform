<footer class="site-footer editorial-footer">
    <div class="wrap">
        <div class="footer-grid">
            <div class="footer-identity">
                <a href="{{ \App\Themes\Edition::route('home') }}" class="footer-brand">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $d['name'] }}" width="104" height="104">
                    @endif
                    <strong>{{ $d['name'] }}</strong>
                </a>
                @if($d['tagline'])
                    <p>{{ $d['tagline'] }}</p>
                @endif
                @if($design->founder())
                    <p>{{ \App\Themes\Edition::say('बेलायत, अस्ट्रेलिया र नेपाली समुदायका समाचार।','News from the UK, Australia and the Nepali community.') }}</p>
                @endif
                <div class="footer-social-links">@foreach(app(\App\Tenancy\CurrentSite::class)->get()->social_links??[] as $network=>$url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ ucfirst($network) }}</a> @endforeach</div>
            </div>
            <div class="footer-links">
                <h3>{{ \App\Themes\Edition::say('समाचार','Explore news') }}</h3>
                @foreach($design->menu($d)->take(8) as $cat)
                    <a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">{{ \App\Themes\Edition::category($cat) }}</a>
                @endforeach
            </div>
            <div class="footer-links">
                <h3>{{ \App\Themes\Edition::say('प्रकाशक','Publisher') }}</h3>
                <a href="{{ \App\Themes\Edition::route('about') }}">{{ \App\Themes\Edition::say('हाम्रो बारेमा','About us') }}</a>
                <a href="{{ \App\Themes\Edition::route('team') }}">{{ \App\Themes\Edition::say('सम्पादकीय टोली','Editorial team') }}</a>
                <a href="{{ \App\Themes\Edition::route('contact') }}">{{ \App\Themes\Edition::say('सम्पर्क','Contact us') }}</a>
                <a href="{{ route('home') }}" lang="ne">नेपाली</a>
                <a href="{{ route('home.en') }}" lang="en">English</a>
                <form class="footer-search" action="{{ \App\Themes\Edition::route('search') }}" method="get"><label class="sr-only" for="footer-q">{{ \App\Themes\Edition::say('समाचार खोज्नुहोस्','Search news') }}</label><input id="footer-q" name="q" required maxlength="100" placeholder="{{ \App\Themes\Edition::say('खोज्नुहोस्...','Search...') }}"><button type="submit" aria-label="Search">↗</button></form>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© {{ $d['name'] }}. {{ \App\Themes\Edition::say('सर्वाधिकार सुरक्षित।','All rights reserved.') }}</span>
            @if($d['footer'])
                <span>{{ $d['footer'] }}</span>
            @endif
        </div>
    </div>
</footer>