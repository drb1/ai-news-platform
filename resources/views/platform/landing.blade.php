<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ config('lnn.platform_name') }} | Intelligent content and website management</title>
<meta name="description" content="An intelligent content and website management platform. Specialised bilingual news publishing and a reviewed pilot for other website categories.">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ config('lnn.platform_name') }} | One newsroom. A wider world.">
<meta property="og:description" content="Create, translate, publish and grow your Nepali and English publication with one platform.">
<meta name="theme-color" content="#fbfaf8">
@if(config('lnn.deployment_role') !== 'production')<meta name="robots" content="noindex,nofollow">@endif
<link rel="stylesheet" href="/css/platform-landing.css?v=6">
<link rel="stylesheet" href="/css/platform-marketing.css?v=1">
<script src="/js/platform-marketing.js?v=1" defer></script>
</head>
@php
$central = !config('remote.mode');
$portal = (config('lnn.force_https') || app()->environment('production') ? 'https://' : 'http://').config('lnn.platform_host').'/platform-admin/customer';
$registration = $central && config('commercial.registration_enabled') && \App\Commercial\CustomerSecurity::mailAvailable();
$catalogue = collect($products ?? [])->groupBy('kind');
$groups = ['cms'=>'Publishing services','managed'=>'Managed services','vps'=>'Dedicated hosting','ai'=>'AI services'];
$launchBundles = \App\Commercial\LaunchCatalogue::bundles();
$ai = $central ? app(\App\Services\GlobalAi::class) : null;
$aiSettings = $ai ? $ai->settings() : [];
$rates = collect(\App\Services\GlobalAi::KINDS)->mapWithKeys(fn($kind)=>[$kind=>(int)($aiSettings['operation_prices_minor'][$kind]??0)])->filter(fn($v)=>$v>0);
$topups = collect($aiSettings['topup_amounts_minor']??[])->filter(fn($v)=>is_int($v)&&$v>=500&&$v<=100000)->unique()->sort()->values();
$aiLabels = ['editor'=>'Editorial assistant','summary'=>'News summary','translation'=>'Article translation','categorise'=>'Categorisation','seo'=>'SEO assistant','factcheck'=>'Fact-checking assistance','social'=>'Social media copy','thumbnail'=>'AI thumbnail','audio'=>'Nepali narration','audio_en'=>'English narration','embedding'=>'Semantic indexing','duplicate'=>'Duplicate detection','moderation'=>'Comment moderation'];
@endphp
<body class="commercial-site marketing-site">
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header market-header">
 <div class="shell nav-inner">
  <a class="brand" href="/" aria-label="{{ config('lnn.platform_name') }} home"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>{{ config('lnn.platform_name') }}<small>Publishing, reimagined</small></span></a>
  <button class="market-menu" type="button" aria-expanded="false" aria-controls="market-navigation" hidden>Menu <span aria-hidden="true">☰</span></button>
  <nav id="market-navigation" aria-label="Main navigation"><a href="#product">Platform</a><a href="#solutions">Solutions</a><a href="#ai">AI studio</a><a href="#hosting">Hosting</a><a href="#migration">Migration</a><a href="#pricing">Pricing</a></nav>
  @if($central)<div class="nav-actions"><a class="text-link" href="{{ $portal }}/login">Sign in</a><a class="button compact" href="{{ route('platform.apply',[],false) }}">Get started <span aria-hidden="true">↗</span></a></div>@endif
 </div>
</header>
<main id="main">
<section class="market-hero">
 <div class="shell hero-layout">
  <div class="hero-copy">
   <p class="market-kicker"><span class="signal"></span> Built for ambitious digital teams</p>
   <h1>One platform.<br><em>More possibilities.</em></h1>
   <p class="intro">Create, manage and grow your digital presence with multilingual content, AI assistance and flexible hosting. Start with our established news platform or discuss the new website workspace pilot.</p>
   <div class="actions">@if($central)<a class="button" href="{{ route('platform.apply',[],false) }}">Build your website <span aria-hidden="true">↗</span></a>@endif<a class="button secondary" href="#product">Explore the platform <span aria-hidden="true">↓</span></a></div>
   <div class="hero-notes"><span>✓ Your own brand</span><span>✓ Your editorial control</span><span>✓ Flexible hosting</span></div>
   @if($launchBundles->isNotEmpty())<p class="hero-price">Managed publishing from <strong>£{{ number_format($launchBundles->min('monthly')/100,2) }}</strong>/month. <a href="#pricing">View plans</a></p>@endif
  </div>
  <div class="hero-visual market-visual" data-hero-visual>
   <div class="market-orbit orbit-one" aria-hidden="true"></div><div class="market-orbit orbit-two" aria-hidden="true"></div>
   <div class="preview-frame market-window" aria-label="Illustrative newsroom interface">
    <div class="preview-top"><span class="window-dots"><i></i><i></i><i></i></span><span>Newsroom / Articles</span><span class="preview-badge">Product illustration</span></div>
    <div class="market-workspace">
     <div class="workspace-rail" aria-hidden="true"><strong>N<span>.</span></strong><span>Overview</span><span class="rail-active">Articles</span><span>Media</span><span>AI Studio</span><span>Design</span><span>Advertising</span><span>Analytics</span><span class="rail-bottom">Settings</span></div>
     <div class="workspace-editor">
      <div class="workspace-title"><div><small>EDITORIAL WORKSPACE</small><strong>Good morning, editor.</strong></div><span class="mini-button">+ New article</span></div>
      <div class="workspace-stats"><div><small>In review</small><strong>08</strong></div><div><small>Scheduled</small><strong>04</strong></div><div><small>Published</small><strong>126</strong></div></div>
      <div class="workspace-story">
       <div class="story-art" aria-hidden="true"><svg viewBox="0 0 320 145" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="hero-sky" x2="0" y2="1"><stop stop-color="#f3c9ae"/><stop offset="1" stop-color="#b8d2cf"/></linearGradient></defs><path fill="url(#hero-sky)" d="M0 0H320V145H0z"/><circle cx="245" cy="40" r="23" fill="#fff1d7"/><path fill="#9baeb0" d="M0 100 76 29 114 68 160 17 226 91 266 54 320 95V145H0z"/><path fill="#e9eeee" d="m76 29 38 39-25-8-14-12-19 2zM160 17l66 74-29-16-37-36-25 22-13 1z"/><path fill="#566e75" d="m0 118 58-34 54 28 67-29 73 36 68-23v49H0z"/><path fill="#2c4a51" d="M0 133Q80 102 155 137T320 122V145H0z"/></svg><span>FEATURED IMAGE</span></div>
       <div class="story-meta"><span>NEPALI EDITION</span><span class="status-pill">Draft</span></div>
       <strong class="sample-title" lang="ne">समाचारको नयाँ अध्याय</strong><div class="skeleton-lines" aria-hidden="true"><i></i><i></i><i></i></div>
       <div class="preview-ai"><span class="sparkle">✦</span><div><strong>English edition ready</strong><small>Review translation before publication</small></div></div>
      </div>
     </div>
    </div>
   </div>
   <div class="market-phone" aria-hidden="true"><div class="phone-top"><strong>NEWS<span>.</span></strong><span>☰</span></div><div class="phone-picture"><svg viewBox="0 0 160 110"><rect width="160" height="110" fill="#c4d4d0"/><circle cx="116" cy="27" r="15" fill="#ffe5ba"/><path d="m0 87 52-64 29 32 32-22 47 55v22H0z" fill="#728f95"/><path d="m0 98 56-20 55 20 49-15v27H0z" fill="#31525a"/></svg></div><small>FEATURE STORY</small><strong lang="ne">समाचारको नयाँ अध्याय</strong><div class="phone-lines"><i></i><i></i></div><div class="phone-audio">▷ &nbsp; Listen to article</div><div class="phone-language">NE &nbsp; | &nbsp; EN</div></div>
   <div class="floating-translation"><span aria-hidden="true">✦</span><div><strong>Two languages. One story.</strong><small>Editorial review stays with you.</small></div></div>
   <p class="visual-caption">Illustrative product preview · example data, not a live customer dashboard</p>
  </div>
 </div>
</section>
<section class="market-proof" aria-label="Platform capabilities"><div class="shell proof-grid">
 @foreach([['NE / EN','Bilingual by design'],['✦','Human-led editorial AI'],['▤','Your own domain & identity'],['◎','Managed or self-hosted']] as [$symbol,$label])<div><span aria-hidden="true">{{ $symbol }}</span><strong>{{ $label }}</strong></div>@endforeach
</div></section>

<section class="shell section market-section" id="solutions">
 <div class="section-head" data-reveal><p class="eyebrow">One CMS, multiple solutions</p><h2>Build for your audience.</h2><p>Choose a specialised workspace based on the kind of website you need. News & Media is our established solution. Other categories are available for reviewed central-hosting pilots after acceptance testing.</p></div>
 <div class="market-bento">
 <article class="bento-card bento-wide" data-reveal><span class="module-index">Established solution · News & Media</span><h3>One newsroom. A wider world.</h3><p>Purpose-built editorial CMS, bilingual news, advertising, audience engagement and reviewed AI workflows.</p><a href="#product">Explore our news platform →</a></article>
 @foreach(['business'=>'Pages, services, team members and portfolios.','blog'=>'Posts, pages and author information.','education'=>'Courses, events and faculty content.','travel'=>'Tour packages, destinations and testimonials.','community'=>'Announcements, events and community information.','professional'=>'Service details, team and client feedback.','directory'=>'Structured listings and information pages.'] as $kind=>$description)
 <article class="bento-card" data-reveal><span class="module-index">Reviewed pilot</span><h3>{{ \App\Cms\WebsiteTypes::LABELS[$kind] }}</h3><p>{{ $description }}</p>@if($central)<a href="{{ route('platform.apply',[],false) }}?website_type={{ $kind }}">Discuss this website →</a>@endif</article>
 @endforeach
 </div><p class="fine-print">Pilot modules provide structured content, not transactional booking, online shops or marketplace functionality. Availability depends on technical review.</p>
</section>
<section class="shell section market-section" id="product">
 <div class="section-head" data-reveal><p class="eyebrow">Our established news publishing solution</p><h2>Everything you need.<br><em>Nothing in your way.</em></h2><p>From the first draft to the reader's screen, manage the full publishing lifecycle without stitching together unrelated services.</p></div>
 <div class="market-bento">
  <article class="bento-card bento-wide bento-editor" data-reveal><span class="module-index">01 / Newsroom CMS</span><h3>A better way to run your editorial desk.</h3><p>Write, edit, collaborate and publish on your schedule. Structured content and revision history keep your newsroom organised.</p><ul class="market-checks"><li>Structured editor, autosave and revisions</li><li>Media library, watermarking and categories</li><li>Staff roles, drafts and scheduled publishing</li></ul><div class="mini-editor" aria-hidden="true"><div><strong>Article title</strong><span>Saved ✓</span></div><div class="mini-toolbar">B &nbsp; <i>I</i> &nbsp; H2 &nbsp; ≡ &nbsp; ↗ &nbsp; ▧</div><div class="mini-lines"><i></i><i></i><i></i><i></i></div><div class="mini-editor-footer"><span>Draft · Revision history</span><b>Schedule →</b></div></div></article>
  <article class="bento-card bento-language" data-reveal><span class="module-index">02 / Bilingual publishing</span><h3>Reach readers in two languages.</h3><p>Create Nepali and English editions, preserve article formatting and approve translations before publication.</p><div class="language-cards" aria-hidden="true"><div><small>NEPALI</small><strong lang="ne">समाचार</strong><span>Original article</span></div><span>↔</span><div><small>ENGLISH</small><strong>News</strong><span>Translated edition</span></div></div></article>
  <article class="bento-card" data-reveal><span class="module-index">03 / Your website</span><h3>Make it unmistakably yours.</h3><p>Responsive news templates, your logo and brand colours, custom domains, image galleries and short-form video.</p><div class="brand-swatches" aria-hidden="true"><span></span><span></span><span></span><span></span><div><i></i><i></i><i></i></div></div></article>
  <article class="bento-card" data-reveal><span class="module-index">04 / Reader engagement</span><h3>Build a loyal audience.</h3><p>Reader accounts, comments with moderation, polls, newsletter subscriptions and social sharing.</p><div class="mini-poll" aria-hidden="true"><strong>Reader poll</strong><div><i style="--bar:78%"></i></div><div><i style="--bar:48%"></i></div><div><i style="--bar:30%"></i></div></div></article>
  <article class="bento-card" data-reveal><span class="module-index">05 / Monetisation</span><h3>Turn your reach into revenue.</h3><p>Manage ad placements, campaigns, sponsorships, reporting and audience insights in your newsroom.</p><div class="mini-chart" aria-hidden="true"><i style="--h:26%"></i><i style="--h:46%"></i><i style="--h:40%"></i><i style="--h:64%"></i><i style="--h:57%"></i><i style="--h:92%"></i><i style="--h:82%"></i></div></article>
 </div>
 <p class="fine-print">Feature availability depends on the selected licence, configured integrations and service availability.</p>
</section>

<section class="market-ai" id="ai">
 <div class="shell section ai-layout">
  <div data-reveal><p class="eyebrow">Your intelligent editorial companion</p><h2>More time for journalism.<br><em>Less repetitive work.</em></h2><p class="section-description">AI supports your editors at every stage of a story. You decide what to approve, edit and publish.</p><div class="ai-mode-list"><div><strong>Included AI</strong><small>Daily operations in eligible managed plans.</small></div><div><strong>Prepaid credits</strong><small>One wallet for additional licensed AI operations.</small></div><div><strong>Bring your own key</strong><small>Use eligible provider integrations under your own account.</small></div></div><a class="button secondary" href="#credits">Explore AI credits <span aria-hidden="true">↗</span></a></div>
  <div class="ai-studio" data-reveal>
   <div class="studio-top"><span class="studio-sparkle">✦</span><div><strong>AI Studio</strong><small>Editorial workflow · illustrative</small></div><span class="studio-status">Human review</span></div>
   <div class="studio-tools">
   @foreach([['Aa','Write & refine','Editorial assistance, headlines and proofreading suggestions.'],['NE','Translate','Bilingual articles and historical batch translation.'],['≡','Summarise','Concise summaries for readers.'],['▷','Narrate','Nepali and English audio news.'],['▧','Create images','AI-assisted thumbnail generation.'],['↗','Optimise','SEO and social media suggestions.'],['⌕','Discover','Semantic search, recommendations and duplicate detection.'],['✓','Review','Fact-checking assistance, categorisation and comment moderation.']] as [$symbol,$label,$description])
    <div class="studio-tool"><span aria-hidden="true">{{ $symbol }}</span><div><strong>{{ $label }}</strong><small>{{ $description }}</small></div></div>
   @endforeach
   </div><div class="studio-footer"><span>AI suggestions require editorial verification.</span><strong>You're in control.</strong></div>
  </div>
 </div>
</section>

<section class="shell section market-section" id="hosting">
 <div class="section-head" data-reveal><p class="eyebrow">Infrastructure that fits your newsroom</p><h2>Publish with confidence.<br><em>Choose how you host.</em></h2><p>Start with a managed package or arrange an independent installation. Keep infrastructure, licensing and AI costs clear.</p></div>
 <div class="hosting-layout">
  <article class="hosting-card" data-reveal><span class="module-index">01 / Managed shared hosting</span><h3>We handle the infrastructure.</h3><p>For publishers who want to focus on news rather than servers.</p><ul class="market-checks"><li>Managed media storage with plan-specific cloud or legacy local allowances</li><li>HTTPS, shared CDN and optimised media delivery</li><li>Scheduled encrypted off-site platform backups</li><li>Infrastructure maintenance and reviewed onboarding</li></ul><a href="#pricing">Compare managed publishing →</a></article>
  <article class="hosting-card" data-reveal><span class="module-index">02 / Independent & dedicated</span><h3>More control over your setup.</h3><p>Use your own server or discuss dedicated managed infrastructure for your organisation.</p><ul class="market-checks"><li>Subscription or lifetime software licensing</li><li>Reviewed remote installation and licensing</li><li>Supported S3-compatible storage and branded CDN options</li><li>Dedicated VPS resources and management by quotation</li></ul>@if($central)<a href="{{ route('platform.apply',[],false) }}">Discuss your requirements →</a>@endif</article>
 </div>
 <div class="infra-strip" data-reveal><div><strong>Tenant isolation</strong><small>Separate publisher workspaces</small></div><div><strong>Secure delivery</strong><small>HTTPS and access controls</small></div><div><strong>Backup & recovery</strong><small>Managed infrastructure protection</small></div><div><strong>Flexible storage</strong><small>Local or supported object storage</small></div></div>
 <p class="fine-print">Dedicated resources, custom CDN, storage integrations and recovery terms depend on the agreed hosting arrangement. Backups do not imply a zero-downtime or instant recovery guarantee.</p>
</section>

<section class="market-migration" id="migration"><div class="shell section migration-layout">
 <div data-reveal><p class="eyebrow">Switch without starting over</p><h2>Your archive.<br><em>Your next chapter.</em></h2><p class="section-description">Already using WordPress? Bring your newsroom to a new home with a reviewed migration of articles, categories, images and historical links.</p>@if($central)<a class="button" href="{{ route('platform.apply',[],false) }}">Discuss a migration <span aria-hidden="true">↗</span></a>@endif</div>
 <ol class="market-steps" data-reveal><li><span>01</span><div><h3>Assess your existing publication</h3><p>Review content volume, media, domain, archive quality and service requirements.</p></div></li><li><span>02</span><div><h3>Import and validate</h3><p>Prepare a test migration, reconcile content and categories, and check legacy links.</p></div></li><li><span>03</span><div><h3>Launch with a reviewed cutover</h3><p>Approve the new website and coordinate domain, TLS and final content synchronisation.</p></div></li></ol>
</div></section>

<section class="shell section market-section market-pricing" id="pricing">
 <div class="section-head centered" data-reveal><p class="eyebrow">Simple, flexible pricing</p><h2>Publishing plans and licensing.</h2><p>Start small, grow at your own pace, and pay for the extra AI and infrastructure you actually need.</p></div>
 @include('platform.marketing-prices',['launchBundles'=>$launchBundles])
 @if(($planGroups ?? collect())->isNotEmpty())
 <details class="software-details" id="software-plans"><summary><span><strong>Software-only publishing plans</strong><small>Own server? Compare monthly, annual and lifetime licences.</small></span><span aria-hidden="true">+</span></summary>
 <div class="pricing-grid plan-grid">
 @foreach($planGroups as $group)
 <article class="pricing-card plan-card" data-public-plan="{{ $group['plan']->id }}">
 <p class="eyebrow">Publishing plan</p><h3>{{ $group['plan']->name }}</h3><p class="plan-limits">{{ $group['plan']->website_limit }} website(s) · {{ $group['plan']->editor_limit }} editor(s)</p>
 @include('platform.plan-price-matrix',['group'=>$group])
 @if($group['features']->isNotEmpty())<ul class="plan-features">@foreach($group['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
 <p class="fine-print">Hosting and provider consumption are separate. Lifetime licences do not include perpetual free updates or AI.</p>
 @if($central)<a class="button secondary" href="{{ route('platform.apply',[],false) }}?plan={{ $group['plan']->id }}">Enquire about this plan ↗</a>@endif
 </article>
 @endforeach
 </div></details>
 @endif
 @if($catalogue->isNotEmpty())
 <details class="software-details"><summary><span><strong>Additional services</strong><small>Explore available migration, managed infrastructure and professional service options.</small></span><span aria-hidden="true">+</span></summary>
 @foreach($groups as $kind=>$label)
 @if($catalogue->has($kind))<h3 class="group-title service-heading">{{ $label }}</h3><div class="pricing-grid">
 @foreach($catalogue->get($kind) as $p)<article class="pricing-card"><h3>{{ $p->name }}</h3><p class="price">£{{ number_format($p->amount_pence/100,2) }} <small>{{ ['monthly'=>'/ month','annual'=>'/ year','once'=>'one-off'][$p->interval] ?? $p->interval }}</small></p><p class="plan-description">{{ $p->description }}</p>@if($central)<a class="button secondary" href="{{ $portal }}/login">Request service ↗</a>@endif</article>@endforeach
 </div>@endif
 @endforeach
 </details>
 @endif
 <p class="fine-print centered">Prices are indicative until confirmed. Taxes, migration, setup, additional usage and support may be separate. Regional Nepal prices are reviewed quotations, not online NPR checkout.</p>
</section>

<section class="market-credit-section" id="credits"><div class="shell section credit-layout">
 <div data-reveal><p class="eyebrow">Transparent AI usage</p><h2>One wallet.<br><em>Many possibilities.</em></h2><p class="section-description">Use included operations first, then buy more credits when your newsroom needs them. <strong>100 credits = £1</strong> of prepaid AI usage.</p>
 @if($topups->isNotEmpty())<div class="credit-packs">@foreach($topups as $amount)<div><strong>{{ number_format($amount) }}</strong><small>credits · £{{ number_format($amount/100,2) }}</small></div>@endforeach</div>@endif
 @if($central)<a class="button secondary" href="{{ route('platform.apply',[],false) }}">Discuss AI access ↗</a>@endif
 <p class="fine-print">Top-ups depend on eligible licences and enabled checkout. Daily included operations reset; purchased credits are separate. Provider attempts may incur charges.</p></div>
 <div class="rate-panel" data-reveal><h3>AI operation prices</h3><p>Current configured retail rates, in credits per operation.</p>
 @if(($aiSettings['enabled']??false)&&$rates->isNotEmpty())
 <dl class="rate-list">@foreach($rates as $kind=>$price)<div><dt>{{ $aiLabels[$kind] }}</dt><dd>{{ number_format($price) }}</dd></div>@endforeach
 @if((int)($aiSettings['historical_translation_price_minor']??$rates->get('translation',0))>0)<div><dt>Historical batch translation / article</dt><dd>{{ number_format((int)($aiSettings['historical_translation_price_minor']??$rates->get('translation',0))) }}</dd></div>@endif
 </dl>
 @else<p class="rate-empty">AI service availability and current rates will be confirmed with your publishing package.</p>@endif
 </div>
</div></section>

<section class="shell section faq-grid market-faq" id="questions"><div data-reveal><p class="eyebrow">Questions, answered</p><h2>Before you launch.</h2><p class="section-description">Everything you need to know before making your next move.</p></div><div class="faq-list" data-reveal>
 @foreach([
 ['Can I use my existing domain?','Yes, subject to domain ownership verification, routing and certificate configuration.'],
 ['Can I publish in Nepali and English?','Yes. Create and manage both editions from the same newsroom, including reviewed translations and language-specific publishing.'],
 ['Will AI publish content without my approval?','AI outputs are reviewable. Your editorial team remains responsible for accuracy and publishing decisions.'],
 ['What happens when I use all my included AI?','Eligible publishers can purchase prepaid credits. Daily allowances do not roll over, and additional requests are subject to usage and budget limits.'],
 ['Do I have to use your hosting?','No. Choose managed shared hosting or arrange a reviewed independent installation or dedicated VPS.'],
 ['Can I migrate my WordPress archive?','Yes, subject to assessment. We review your archive and media, perform a test import and agree a cutover.'],
 ['What does a lifetime licence include?','The software licence is separate from hosting, provider consumption, ongoing updates and technical support. The exact agreement is confirmed before purchase.'],
 ['Will an enquiry charge me?','No. We review enquiries before provisioning. Payment and service agreements are handled separately.']
 ] as [$question,$answer])<details><summary>{{ $question }}<span aria-hidden="true">+</span></summary><p>{{ $answer }}</p></details>@endforeach
 </div></section>
@if($central)<section class="shell section final-section"><div class="closing market-closing" data-reveal><div><p class="eyebrow">The future of your newsroom</p><h2>Build your next<br>digital experience.</h2><p>Start a new publication or give your existing newsroom a fresh start.</p></div><div class="actions"><a class="button" href="{{ route('platform.apply',[],false) }}">Let's discuss your newsroom ↗</a>@if($registration)<a class="button secondary" href="{{ $portal }}/register">Create customer account</a>@else<a class="button secondary" href="{{ $portal }}/login">Customer sign in</a>@endif</div></div></section>@endif
</main>
<footer class="site-footer market-footer"><div class="shell footer-inner"><div><a class="brand" href="/">{{ config('lnn.platform_name') }}</a><p>The intelligent platform for independent news publishing.</p><p>{{ config('commercial.legal_name') }} {{ config('commercial.legal_address') }}</p>@if(config('commercial.contact_email'))<p><a href="mailto:{{ config('commercial.contact_email') }}">{{ config('commercial.contact_email') }}</a></p>@endif</div><div><strong>Platform</strong><a href="#product">News CMS</a><a href="#ai">AI studio</a><a href="#credits">AI credits</a><a href="#hosting">Hosting</a></div><div><strong>Resources</strong><a href="#pricing">Pricing</a><a href="#software-plans">Software licences</a><a href="#migration">Migration</a><a href="#questions">FAQs</a></div><div><strong>Get started</strong>@if($central)<a href="{{ route('platform.apply',[],false) }}">Publisher enquiry</a><a href="{{ $portal }}/login">Customer portal</a>@if($registration)<a href="{{ $portal }}/register">Create account</a>@endif @endif</div></div><div class="shell footer-bottom"><span>© {{ now()->year }} {{ config('lnn.platform_name') }}</span><span>Service terms are presented before ordering.</span></div></footer>
</body></html>
