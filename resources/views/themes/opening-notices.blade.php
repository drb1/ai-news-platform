@unless(app(\App\Themes\Design::class)->preview())
<dialog id="opening-notices" class="opening-notices" aria-label="{{ \App\Themes\Edition::say('सूचना','Website notices') }}" data-source="{{ route('website.notices.public',[],false) }}" data-link-label="{{ \App\Themes\Edition::say('थप जानकारी','Learn more') }}">
 <div class="opening-notice-bar"><strong>{{ \App\Themes\Edition::say('सूचना','Notice') }} <span data-notice-count></span></strong><button type="button" data-notice-close aria-label="{{ \App\Themes\Edition::say('सबै बन्द गर्नुहोस्','Close all notices') }}">×</button></div>
 <div data-notice-stage></div>
 <div class="opening-notice-actions"><button class="button secondary" type="button" data-notice-next>{{ \App\Themes\Edition::say('अर्को / बन्द','Next / dismiss') }}</button></div>
</dialog>
<script src="/js/opening-notices.js?v=1" defer></script>
@endunless
