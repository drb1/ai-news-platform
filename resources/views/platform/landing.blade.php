<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ config('lnn.platform_name') }} | AI-powered bilingual news publishing</title>
<meta name="description" content="Launch or migrate your Nepali and English news website with an AI-assisted newsroom, media management, advertising and flexible hosting.">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ config('lnn.platform_name') }} | Publish in two languages, from one newsroom">
<meta property="og:description" content="Bilingual publishing, editorial AI, WordPress migration and managed news hosting.">
<meta name="theme-color" content="#f9fafc">
@if(config('lnn.deployment_role') !== 'production')<meta name="robots" content="noindex,nofollow">@endif
<link rel="stylesheet" href="/css/platform-landing.css?v=6">
</head>
@php
$central = !config('remote.mode');
$portal = (config('lnn.force_https') || app()->environment('production') ? 'https://' : 'http://').config('lnn.platform_host').'/platform-admin/customer';
$registration = $central && config('commercial.registration_enabled') && \App\Commercial\CustomerSecurity::mailAvailable();
$catalogue = collect($products ?? [])->groupBy('kind');
$groups = ['cms'=>'Additional publishing services','managed'=>'Managed services','vps'=>'VPS hosting','ai'=>'AI services'];
@endphp
<body class="commercial-site">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
 <div class="shell nav-inner">
  <a class="brand" href="/" aria-label="{{ config('lnn.platform_name') }} home"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>{{ config('lnn.platform_name') }}<small>Publishing platform</small></span></a>
  <nav aria-label="Main navigation"><a href="#product">Product</a><a href="#migration">Migration</a><a href="#pricing">Pricing</a><a href="#questions">FAQs</a></nav>
  @if($central)<div class="nav-actions"><a class="text-link" href="{{ $portal }}/login">Sign in</a><a class="button compact" href="{{ route('platform.apply',[],false) }}">Get started <span aria-hidden="true">↗</span></a></div>@endif
 </div>
</header>
<main id="main">
<section class="shell hero">
 <div class="hero-copy">
  <p class="eyebrow"><span class="signal"></span> Built for independent newsrooms</p>
  <h1>One newsroom.<br>Two languages.<br><span>More possibilities.</span></h1>
  <p class="intro">Launch a modern Nepali and English news website. Write, translate, publish and manage your digital publication from one place, with AI to assist your editors and hosting options that fit your newsroom.</p>
  <div class="actions">@if($central)<a class="button" href="{{ route('platform.apply',[],false) }}">Discuss your newsroom <span aria-hidden="true">↗</span></a>@endif<a class="button secondary" href="#product">Explore the product <span aria-hidden="true">↓</span></a></div>
  <p class="microcopy">Your brand. Your editorial decisions. Your choice of hosting.</p>
 </div>
 <div class="hero-visual">
  <div class="preview-frame" role="img" aria-label="Illustrative newsroom interface showing a bilingual draft article, an editorial review checklist and a mobile news website.">
   <div class="preview-top"><span class="window-dots"><i></i><i></i><i></i></span><span>Newsroom workspace</span><span class="preview-badge">Product illustration</span></div>
   <div class="preview-body">
    <div class="preview-sidebar"><span class="side-logo">N<span>.</span></span><span class="side-active">Articles</span><span>Media</span><span>AI tools</span><span>Design</span><span>Advertising</span><span>Analytics</span></div>
    <div class="preview-editor">
     <div class="preview-heading"><div><small>EDITORIAL DESK</small><strong>Article editor</strong></div><span class="draft">Draft</span></div>
     <div class="preview-tabs"><span class="selected">नेपाली</span><span>English</span></div>
     <div class="preview-picture"><div class="picture-orb"></div><div class="mountain mountain-back"></div><div class="mountain mountain-front"></div><span>FEATURED IMAGE</span></div>
     <strong class="sample-title">समाचारको नयाँ अध्याय</strong><div class="skeleton-lines"><i></i><i></i><i></i></div>
     <div class="preview-ai"><span class="sparkle">✦</span><div><strong>Translation ready for review</strong><small>Editors remain in control of publication.</small></div></div>
     <div class="preview-checks"><span>✓ Media</span><span>✓ Summary</span><span>Review edition</span></div>
    </div>
   </div>
  </div>
  <div class="phone-preview" aria-hidden="true"><div class="phone-top"><strong>NEWS<span>.</span></strong><span>☰</span></div><div class="phone-image"><i></i></div><small>FEATURE STORY</small><strong>समाचारको नयाँ अध्याय</strong><div class="phone-lines"><i></i><i></i></div><div class="phone-audio">▷ &nbsp; Listen to article</div><span class="phone-bottom">NE &nbsp; | &nbsp; EN</span></div>
  <p class="visual-caption">Illustrative product preview · not a live customer dashboard</p>
 </div>
</section>
<section class="benefit-strip" aria-label="Key capabilities"><div class="shell benefit-inner"><div><span>01</span><strong>Nepali + English</strong><small>Bilingual publishing</small></div><div><span>02</span><strong>AI with review</strong><small>Editorial control</small></div><div><span>03</span><strong>Your own brand</strong><small>Publisher websites</small></div><div><span>04</span><strong>Flexible hosting</strong><small>Managed or your server</small></div></div></section>
<section class="shell section" id="product">
 <div class="section-head"><p class="eyebrow">The publishing platform</p><h2>Everything your newsroom needs to publish with confidence.</h2><p>Purpose-built tools for digital news, rather than a collection of unrelated plugins.</p></div>
 <div class="feature-grid">
 @foreach([
 ['NE / EN','Bilingual publishing','Write in Nepali or English, prepare the other edition and review it before publishing.'],
 ['✦','Editorial AI','Request translation, summaries, headline and SEO suggestions, and editorial assistance. Review generated content before use.'],
 ['▷','Audio and visual news','Create eligible audio news in both languages, manage images, galleries, video and short-form news.'],
 ['▤','A professional newsroom','Structured article editing, media management, revisions, autosave, categories and scheduled publishing.'],
 ['↗','Reader engagement','Offer comments, polls, newsletters and sharing tools, with moderation controls for your newsroom.'],
 ['▥','Monetise your publication','Manage advertisement placements and campaigns, sponsorships and reporting for advertisers.'],
 ['◎','Your brand and website','Configure your publication’s identity, layouts and domain with a responsive reading experience.'],
 ['↔','Hosting and delivery','Choose managed publishing or a reviewed self-hosted installation. Central hosting supports optimised image delivery and HTTPS.']
 ] as [$symbol,$title,$description])
 <article class="feature"><span class="feature-icon" aria-hidden="true">{{ $symbol }}</span><h3>{{ $title }}</h3><p>{{ $description }}</p></article>
 @endforeach
 </div><p class="fine-print">AI, hosting and individual features depend on the selected licence, configured integrations and service availability.</p>
</section>
<section class="workflow-section" id="migration"><div class="shell workflow-grid">
 <div><p class="eyebrow">Switch without starting over</p><h2>Bring your existing newsroom with you.</h2><p class="section-description">Already running a WordPress news site? Request a reviewed migration of your archive and media, with a test import before your domain is switched.</p>@if($central)<a class="button" href="{{ route('platform.apply',[],false) }}">Discuss a migration <span aria-hidden="true">↗</span></a>@endif</div>
 <ol class="steps"><li><span>01</span><div><h3>Review your publication</h3><p>Discuss your archive, current domain, media, licence and hosting requirements.</p></div></li><li><span>02</span><div><h3>Prepare and verify an import</h3><p>Review the transferred articles, categories, media and legacy links before launch.</p></div></li><li><span>03</span><div><h3>Launch on your domain</h3><p>Agree the cutover and configuration with the team. Keep backups of the original publication.</p></div></li></ol>
</div></section>
<section class="shell section" id="pricing">
 <div class="section-head"><p class="eyebrow">Flexible service options</p><h2>Choose what fits your publication.</h2><p>Start with a reviewed publishing licence, hosting or a combined service. Subscription and lifetime licensing can be discussed during onboarding.</p></div>
 @include('platform.launch-bundles',['launchBundles'=>\App\Commercial\LaunchCatalogue::bundles()])
 @if(($planGroups ?? collect())->isNotEmpty())
 <div class="catalogue-group"><h3 class="group-title">Software-only publishing plans</h3><p class="group-description">Compare features and choose an available billing period in your currency. Software licences and hosting are priced separately unless your agreement states otherwise.</p>
 <div class="pricing-grid plan-grid">
 @foreach($planGroups as $group)
 <article class="pricing-card plan-card" data-public-plan="{{ $group['plan']->id }}">
 <p class="eyebrow">Publishing plan</p>
 <h3>{{ $group['plan']->name }}</h3>
 <p class="plan-limits">{{ $group['plan']->website_limit }} website(s) · {{ $group['plan']->editor_limit }} editor(s)</p>
 @include('platform.plan-price-matrix',['group'=>$group])
 @if($group['features']->isNotEmpty())<ul class="plan-features">@foreach($group['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
 @if($central)<a class="button" href="{{ route('platform.apply',[],false) }}?plan={{ $group['plan']->id }}">Enquire about this plan <span aria-hidden="true">↗</span></a>@endif
 </article>
 @endforeach
 </div></div>
 @endif
 @if($catalogue->isNotEmpty())
 <h3 class="group-title service-heading">Additional services</h3>
 @foreach($groups as $kind=>$label)
 @if($catalogue->has($kind))
 <div class="catalogue-group"><h3 class="group-title">{{ $label }}</h3><div class="pricing-grid">
 @foreach($catalogue->get($kind) as $p)
 <article class="pricing-card"><p class="eyebrow">{{ $label }}</p><h3>{{ $p->name }}</h3><p class="price">£{{ number_format($p->amount_pence/100,2) }} <small>{{ ['monthly'=>'/ month','annual'=>'/ year','once'=>'one-off'][$p->interval] ?? $p->interval }}</small></p><p class="plan-description">{{ $p->description }}</p>@if($central)<a class="button secondary" href="{{ $portal }}/login">Request service <span aria-hidden="true">↗</span></a>@endif</article>
 @endforeach
 </div></div>
 @endif
 @endforeach
 @else
 <div class="pricing-grid service-heading">@foreach([['Publishing licence','Bilingual CMS and eligible AI features. Discuss subscription or lifetime access.'],['Managed publishing','Publishing and hosted infrastructure with reviewed setup and service options.'],['Your own server','Independent hosting or dedicated VPS configuration, subject to technical review.']] as [$title,$description])<article class="pricing-card"><p class="eyebrow">Discuss your package</p><h3>{{ $title }}</h3><p class="price quote">Request a quote</p><p class="plan-description">{{ $description }}</p>@if($central)<a class="button secondary" href="{{ route('platform.apply',[],false) }}">Enquire <span aria-hidden="true">↗</span></a>@endif</article>@endforeach</div>
 @endif
 <p class="fine-print">Published prices are indicative until an order is reviewed. Hosting, AI usage, taxes, setup and support may be charged separately. A lifetime licence does not imply free ongoing hosting or AI usage.</p>
</section>
<section class="shell section faq-grid" id="questions"><div><p class="eyebrow">Questions, answered</p><h2>Before you launch.</h2><p class="section-description">Understand how the platform, licensing and onboarding work.</p></div><div class="faq-list">
 @foreach([
 ['Can I use my existing domain?','Yes, subject to domain ownership verification and routing configuration. We review DNS and certificate requirements before cutover.'],
 ['Does AI publish articles automatically?','The platform provides reviewable AI outputs. Editorial decisions remain with your newsroom; generated information should be checked before use.'],
 ['Do I need to use your hosting?','No. Managed hosting and independent installations can be discussed, subject to licence and technical review.'],
 ['Can you migrate my WordPress archive?','You can request migration assistance. We review the archive and media, test the import and agree a cutover. Compatibility is assessed case by case.'],
 ['Is a lifetime licence available?','You can request lifetime licensing for review. Ongoing hosting, AI consumption and support may have separate charges.'],
 ['Will an enquiry or registration charge me?','No. An enquiry is reviewed before provisioning. Service orders and payment authorisations are separate.']
 ] as [$question,$answer])<details><summary>{{ $question }}<span aria-hidden="true">+</span></summary><p>{{ $answer }}</p></details>@endforeach
 </div></section>
@if($central)<section class="shell section"><div class="closing"><div><p class="eyebrow">Your next chapter</p><h2>Build a newsroom that belongs to you.</h2><p>Tell us about your publication. We’ll review your requirements and discuss the right setup.</p></div><div class="actions"><a class="button" href="{{ route('platform.apply',[],false) }}">Start a conversation <span aria-hidden="true">↗</span></a>@if($registration)<a class="button secondary" href="{{ $portal }}/register">Create customer account</a>@else<a class="button secondary" href="{{ $portal }}/login">Customer sign in</a>@endif</div></div></section>@endif
</main>
<footer class="site-footer"><div class="shell footer-inner"><div><a class="brand" href="/">{{ config('lnn.platform_name') }}</a><p>Independent publishing, built around your newsroom.</p><p>{{ config('commercial.legal_name') }} {{ config('commercial.legal_address') }}</p>@if(config('commercial.contact_email'))<p><a href="mailto:{{ config('commercial.contact_email') }}">{{ config('commercial.contact_email') }}</a></p>@endif</div><div><strong>Product</strong><a href="#product">News CMS</a><a href="#migration">Migration</a><a href="#pricing">Service options</a></div><div><strong>Customers</strong><a href="#questions">FAQs</a>@if($central)<a href="{{ route('platform.apply',[],false) }}">Publisher enquiry</a><a href="{{ $portal }}/login">Customer portal</a>@if($registration)<a href="{{ $portal }}/register">Create account</a>@endif @endif</div></div><div class="shell footer-bottom"><span>© {{ now()->year }} {{ config('lnn.platform_name') }}</span><span>Service terms are presented before ordering.</span></div></footer>
</body></html>
