<!doctype html><html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $entry?($entry->published['title'].' | '):($collection?\App\Cms\WebsiteTypes::TITLES[$collection].' | ':'') }}{{ $site->name }}</title><meta name="description" content="{{ $entry->published['seo_description']??$entry->published['summary']??$site->tagline??'' }}">@if(!$site->search_indexing||config('lnn.deployment_role')!=='production')<meta name="robots" content="noindex,nofollow">@endif
<link rel="stylesheet" href="/css/cms-public.css?v=1"></head>
<body class="cms-public theme-{{ \App\Cms\WebsiteTypes::theme($site) }}">
<a class="skip-link" href="#main">Skip to content</a>
<header><div class="cms-shell cms-nav"><a class="cms-brand" href="{{ $locale==='ne'?route('cms.public.ne'):route('home') }}">{{ $site->name }}</a><nav aria-label="Website navigation">@foreach($nav as $page)<a href="{{ route('cms.public.entry',[$locale,'page',$page->slug]) }}">{{ $page->published['title'] }}</a>@endforeach @foreach(array_diff($modules,['page']) as $module)<a href="{{ route('cms.public.collection',[$locale,$module]) }}">{{ \App\Cms\WebsiteTypes::TITLES[$module] }}</a>@endforeach @if($site->publisher_profile['cms_contact_enabled']??false)<a href="#contact">Contact</a>@endif</nav><div class="cms-languages"><a href="{{ route('home') }}" lang="en">EN</a><a href="{{ route('cms.public.ne') }}" lang="ne">ने</a></div></div></header>
<main id="main">
@if($entry)
<section class="cms-shell cms-section cms-heading"><p class="cms-kicker">{{ $site->name }}</p><h1>{{ $entry->published['title'] }}</h1>@if($entry->published['summary']??false)<p>{{ $entry->published['summary'] }}</p>@endif
@foreach($entry->published['fields']??[] as $key=>$value)@if($value!=='')<div class="cms-field"><strong>{{ \App\Cms\WebsiteTypes::FIELDS[$entry->type][$key]??ucfirst($key) }}</strong> {{ $value }}</div>@endif @endforeach
</section>
@foreach($entry->published['blocks']??[] as $block)
<section class="cms-section cms-block cms-block-{{ $block['type'] }}"><div class="cms-shell">
@if($block['heading']??false)<h2>{{ $block['heading'] }}</h2>@endif
@if(($block['type']??'')==='image'&&($block['asset_id']??null))<img src="{{ route('cms.public.image',[$entry->id,$block['asset_id']]) }}" alt="{{ $block['label']??'' }}" loading="lazy" decoding="async">@endif
@if($block['text']??false)<p class="cms-text">{{ $block['text'] }}</p>@endif
@if(($block['type']??'')==='cta'&&\App\Cms\EntryData::safeLink($block['link']??''))<a class="cms-button" href="{{ $block['link'] }}">{{ $block['label']?:'Learn more' }} ↗</a>@endif
</div></section>
@endforeach
@elseif($collection)
<section class="cms-shell cms-section cms-heading"><p class="cms-kicker">{{ $site->name }}</p><h1>{{ \App\Cms\WebsiteTypes::TITLES[$collection] }}</h1><div class="cms-grid">@forelse($entries as $item)@include('cms.public-card',['item'=>$item])@empty<p>No published content yet.</p>@endforelse</div><div class="cms-pagination">@if($entries->previousPageUrl())<a href="{{ $entries->previousPageUrl() }}">Previous</a>@endif @if($entries->nextPageUrl())<a href="{{ $entries->nextPageUrl() }}">Next</a>@endif</div></section>
@else
<section class="cms-shell cms-section cms-heading"><p class="cms-kicker">{{ \App\Cms\WebsiteTypes::label($site) }}</p><h1>{{ $site->name }}</h1>@if($site->tagline)<p>{{ $site->tagline }}</p>@endif</section>
@endif
@foreach($homeCollections as $type=>$items)<section class="cms-shell cms-section"><div class="cms-section-head"><h2>{{ \App\Cms\WebsiteTypes::TITLES[$type] }}</h2><a href="{{ route('cms.public.collection',[$locale,$type]) }}">View all →</a></div><div class="cms-grid">@foreach($items as $item)@include('cms.public-card',['item'=>$item])@endforeach</div></section>@endforeach
@if($site->publisher_profile['cms_contact_enabled']??false)<section class="cms-contact cms-section" id="contact"><div class="cms-shell"><h2>Contact us</h2><p>Send an enquiry. Do not include sensitive personal information.</p>@if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('cms.public.contact') }}">@csrf<input type="hidden" name="locale" value="{{ $locale }}"><label>Your name<input name="name" autocomplete="name" maxlength="150" required></label><label>Email<input name="email" type="email" autocomplete="email" maxlength="254" required></label><label>Message<textarea name="message" maxlength="2000" rows="5" required></textarea></label><div hidden><input name="website_url" tabindex="-1" autocomplete="off"></div><label class="cms-consent"><input type="checkbox" name="consent" value="1" required> I agree to be contacted about this enquiry. My details will be stored by this website for review.</label><button class="cms-button">Send enquiry</button></form>@include('themes.captcha')</div></section>@endif
</main><footer><div class="cms-shell"><strong>{{ $site->name }}</strong><p>© {{ now()->year }} {{ $site->name }}</p></div></footer></body></html>
