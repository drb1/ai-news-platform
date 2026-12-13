<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Publisher enquiry | {{ config('lnn.platform_name') }}</title>
<meta name="description" content="Discuss your bilingual newsroom, migration, publishing licence and hosting requirements.">
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/css/platform-landing.css?v=6">
@include('themes.captcha')
</head>
<body class="commercial-site">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header"><div class="shell nav-inner"><a class="brand" href="/"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>{{ config('lnn.platform_name') }}<small>Publishing platform</small></span></a><nav aria-label="Main navigation"><a href="/#product">Product</a><a href="/#pricing">Pricing</a><a href="/#questions">FAQs</a></nav></div></header>
<main class="shell apply-main" id="main">
<a class="back-link" href="/">← Back to the platform</a>
<div class="apply-grid">
<section class="apply-intro"><p class="eyebrow">Publisher onboarding</p><h1>Let’s build your newsroom.</h1><p>Whether you are launching a publication or migrating an existing news archive, tell us what you need. We will review your requirements before you commit to a service.</p>
<ol class="steps"><li><span>01</span><div><h3>Tell us about your publication</h3><p>Share your brand, domain and hosting preferences.</p></div></li><li><span>02</span><div><h3>Review the right setup</h3><p>Discuss licensing, AI usage, migration and service costs.</p></div></li><li><span>03</span><div><h3>Agree the launch</h3><p>Confirm the configuration before provisioning or payment.</p></div></li></ol>
@php
$requestedType=request()->query('website_type','news');
$requestedType=is_string($requestedType)&&isset(\App\Cms\WebsiteTypes::LABELS[$requestedType])?$requestedType:'news';
$bundleQuery=request()->query('bundle','');
$planQuery=request()->query('plan','');
$selectedBundle=\App\Commercial\LaunchCatalogue::bundles()->first(fn($bundle)=>is_string($bundleQuery)&&$bundle['tier']===$bundleQuery);
$selectedPlan=($planGroups ?? collect())->first(fn($group)=>is_string($planQuery)&&(string)$group['plan']->id===$planQuery);
$selectedMarket=in_array(request()->query('market'),['GBP','NPR'],true)?request()->query('market'):'GBP';
$selectedPeriod=in_array(request()->query('period'),['monthly','annual'],true)?request()->query('period'):'monthly';
$selectedBundleAmount=$selectedBundle?($selectedMarket==='GBP'?$selectedBundle[$selectedPeriod]/100:$selectedBundle[$selectedPeriod==='annual'?'npr_annual':'npr']):null;
@endphp
@if($selectedBundle)
<div class="licence-prices"><h2>Selected managed publishing package</h2><strong>{{ $selectedBundle['name'] }} · {{ $selectedMarket }} {{ number_format($selectedBundleAmount,2) }} / {{ $selectedPeriod==='annual'?'year':'month' }}</strong><p>{{ $selectedBundle['plan']->editor_limit }} staff seats · {{ $selectedBundle['storage'] }} GiB managed storage. @if($selectedMarket==='NPR')Regional quotation; reviewed setup only.@endif</p></div>
@endif
@if(($planGroups ?? collect())->isNotEmpty())
<div class="licence-prices"><h2>Published licence prices</h2>
@foreach($planGroups as $group)
<details class="apply-plan" @if($selectedPlan && $selectedPlan['plan']->id === $group['plan']->id) open @endif>
<summary>{{ $group['plan']->name }}<span aria-hidden="true">+</span></summary>
@include('platform.plan-price-matrix',['group'=>$group])
</details>
@endforeach
<p class="fine-print">Hosting, AI usage, taxes and support may be separate.</p></div>
@endif
</section>
<section class="apply-form" aria-labelledby="enquiry-title">
@if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="errors" role="alert"><strong>Please review the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<h2 id="enquiry-title">Publisher enquiry</h2><p>Fields marked * are required.</p>
<form method="post" action="{{ route('platform.apply.submit') }}">@csrf
<div class="form-grid">
<label class="field full">Website category<select name="website_type">@foreach(\App\Cms\WebsiteTypes::LABELS as $type=>$label)<option value="{{ $type }}" @selected(old('website_type',$requestedType)===$type)>{{ $label }}{{ $type==='news'?'':' — reviewed pilot' }}</option>@endforeach</select></label>
<label class="field">Publisher name *<input name="publisher" required maxlength="150" autocomplete="organization" value="{{ old('publisher') }}" placeholder="Your publication"></label>
<label class="field">Contact name *<input name="contact" required maxlength="150" autocomplete="name" value="{{ old('contact') }}" placeholder="Full name"></label>
<label class="field full">Email address *<input type="email" name="email" required maxlength="254" autocomplete="email" value="{{ old('email') }}" placeholder="you@example.com"></label>
<label class="field full">Existing or desired domain<input name="domain" maxlength="253" autocomplete="off" value="{{ old('domain') }}" placeholder="news.example.com"><small>Enter a hostname without https:// or a path. Leave blank if undecided.</small></label>
<label class="field">Hosting preference *<select name="hosting" required><option value="managed" @selected(old('hosting',$selectedPlan?'self-hosted':'managed')==='managed')>Managed by platform</option><option value="self-hosted" @selected(old('hosting',$selectedPlan?'self-hosted':'managed')==='self-hosted')>Our own server</option></select></label>
<label class="field">Licence preference *<select name="licence" required><option value="undecided" @selected(old('licence',$selectedBundle?'subscription':'undecided')==='undecided')>Discuss options</option><option value="subscription" @selected(old('licence')==='subscription')>Subscription</option><option value="lifetime" @selected(old('licence')==='lifetime')>Lifetime</option></select></label>
<label class="field full">Tell us about your requirements<textarea name="message" maxlength="2000" rows="5" placeholder="New website, WordPress migration, languages, archive size, hosting or anything else...">{{ old('message',$selectedBundle ? 'Interested in managed publishing: '.$selectedBundle['name'].' / '.$selectedMarket.' / '.$selectedPeriod : ($selectedPlan ? 'Interested in publishing plan: '.$selectedPlan['plan']->name : '')) }}</textarea><small>Up to 2,000 characters. Do not include passwords or API keys.</small></label>
</div>
<div hidden><input name="website_url" tabindex="-1" autocomplete="off"></div>
<label class="consent"><input type="checkbox" name="consent" value="1" required @checked(old('consent'))><span>I agree to be contacted about this enquiry. The platform stores the submitted contact details for review.</span></label>
<button class="button" type="submit">Submit enquiry <span aria-hidden="true">↗</span></button>
<p class="fine-print">No automatic payment, licence grant or deployment is made by submitting this form.</p>
</form></section></div>
</main><footer class="site-footer"><div class="shell footer-bottom"><span>© {{ now()->year }} {{ config('lnn.platform_name') }}</span>@if(config('commercial.contact_email'))<a href="mailto:{{ config('commercial.contact_email') }}">{{ config('commercial.contact_email') }}</a>@endif</div></footer>
</body></html>
