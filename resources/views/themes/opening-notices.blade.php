@unless(app(\App\Themes\Design::class)->preview())
<template id="opening-notices-template" data-source="{{ route('website.notices.public',[],false) }}">
 <dialog class="opening-notices" aria-label="{{ \App\Themes\Edition::say('सूचना','Website notice') }}">
  <div data-notice-stage></div>
  <button type="button" data-notice-close aria-label="{{ \App\Themes\Edition::say('सूचना बन्द गर्नुहोस्','Close notice') }}" autofocus>×</button>
 </dialog>
</template>
<script src="/js/opening-notices.js?v=3" defer></script>
@endunless
