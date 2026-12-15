<footer class="site-footer editorial-footer">
    <div class="wrap">
        <div class="footer-grid">
            <div class="footer-identity">
                <a href="{{ \App\Themes\Edition::route('home') }}" class="footer-brand">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="" width="104" height="104">
                    @endif
                    <strong>{{ $d['name'] }}</strong>
                </a>
                @if($d['tagline'])
                    <p>{{ $d['tagline'] }}</p>
                @endif
                @php($footerProfile=app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile??[])
                @php($footerField=$en?'footer_description_en':'footer_description_ne')
                @if(!empty($footerProfile[$footerField]))
                    @if(\App\Editorial\PublisherPageContent::format($footerProfile,$footerField)==='html')
                        <div class="footer-profile-description">{!! \App\Editorial\PublisherPageContent::html($footerProfile,$footerField) !!}</div>
                    @else
                        <p>{{ $footerProfile[$footerField] }}</p>
                    @endif
                @endif
                <div class="footer-social-links" aria-label="{{ \App\Themes\Edition::say('सामाजिक सञ्जाल','Social media') }}">
                    @foreach(app(\App\Tenancy\CurrentSite::class)->get()->social_links??[] as $network=>$url)
                        @if(is_string($url) && in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true))
                            @php($socialName=match(strtolower($network)){'twitter','x'=>'X','linkedin'=>'LinkedIn','youtube'=>'YouTube','tiktok'=>'TikTok','whatsapp'=>'WhatsApp',default=>ucfirst($network)})
                            <a class="footer-social-icon" href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $socialName }}" title="{{ $socialName }}">@include('themes.social-icon',['network'=>strtolower($network)])</a>
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="footer-links">
                <h3>{{ \App\Themes\Edition::say('समाचार','Explore news') }}</h3>
                <a href="{{ \App\Themes\Edition::route('shorts') }}">{{ \App\Themes\Edition::say('छोटा भिडियो','Shorts') }}</a>
                @foreach($design->menu($d)->reject(fn($cat)=>in_array($cat->slug,['shorts','demo-shorts'],true))->take(8) as $cat)
                    <a href="{{ \App\Themes\Edition::route('category',$cat->slug) }}">{{ \App\Themes\Edition::category($cat) }}</a>
                @endforeach
            </div>
            <div class="footer-links">
                <h3>{{ \App\Themes\Edition::say('प्रकाशक','Publisher') }}</h3>
                <a href="{{ \App\Themes\Edition::route('about') }}">{{ \App\Themes\Edition::say('हाम्रो बारेमा','About us') }}</a>
                <a href="{{ \App\Themes\Edition::route('team') }}">{{ \App\Themes\Edition::say('सम्पादकीय टोली','Editorial team') }}</a>
                <a href="{{ \App\Themes\Edition::route('contact') }}">{{ \App\Themes\Edition::say('सम्पर्क','Contact us') }}</a>
                <a href="{{ \App\Themes\Edition::route('privacy') }}">{{ \App\Themes\Edition::say('गोपनीयता','Privacy policy') }}</a>
                <a href="{{ \App\Themes\Edition::route('terms') }}">{{ \App\Themes\Edition::say('प्रयोगका सर्तहरू','Terms of use') }}</a>
                <a href="{{ route('home') }}" lang="ne">नेपाली</a>
                <a href="{{ route('home.en') }}" lang="en">English</a>
        @if(app(\App\Tenancy\CurrentSite::class)->get()->newsletter_enabled)
        <section class="footer-newsletter footer-newsletter-inline">
            <h3>{{ \App\Themes\Edition::say('समाचारपत्र','Newsletter') }}</h3>
            @if(session('newsletter_notice'))<p role="status">{{ session('newsletter_notice') }}</p>@endif
            <form method="post" action="{{ route('newsletter.subscribe') }}" class="footer-subscribe-form">@csrf
                <input type="hidden" name="language" value="{{ $en?'en':'ne' }}">
                <label class="sr-only" for="footer-email">{{ \App\Themes\Edition::say('इमेल','Email') }}</label><div class="footer-subscribe-row"><input id="footer-email" type="email" name="email" required maxlength="254" autocomplete="email" placeholder="{{ \App\Themes\Edition::say('इमेल ठेगाना','Email address') }}"><button type="submit" aria-label="{{ \App\Themes\Edition::say('सदस्यता लिनुहोस्','Subscribe') }}">↗</button></div>
                <label class="checkbox"><input type="checkbox" name="consent" value="1" required> {{ \App\Themes\Edition::say('म समाचारपत्र प्राप्त गर्न सहमत छु।','I agree to receive news emails. I can unsubscribe at any time.') }}</label>

            </form>
        </section>
        @endif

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