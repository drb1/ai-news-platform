@extends('platform.layout')
@section('title',$organisation->name)
@section('content')
<a href="{{ route('platform.organisations') }}">← All publishers</a><h1>{{ $organisation->name }}</h1>
<section class="panel"><h2>Setup checklist</h2><p class="muted">Review the recorded configuration. This is not a live connectivity or launch-readiness test.</p>
@foreach($organisation->websites as $site)
<div class="workspace-tile"><h3>{{ $site->name }}</h3><p class="muted">{{ $site->domain }}</p>
@php
    $offer = $site->publisher_profile['onboarding_offer'] ?? null;
@endphp
@if($offer)
    <details>
        <summary>Original agreed package and catalogue price</summary>
        <p>{{ $offer['type']==='managed_hosting'?'Software + hosting':'Software only' }} · {{ $offer['plan_name'] }}</p>
        <p>Software: {{ $offer['currency'] }} {{ number_format($offer['software_amount_minor']/100,2) }} · {{ ucfirst($offer['software_period']) }}</p>
        @if($offer['type']==='managed_hosting')
            <p>Hosting: {{ $offer['hosting_package_name'] }} · £{{ number_format($offer['hosting_first_period_pence']/100,2) }} per {{ $offer['hosting_interval']==='annual'?'year':'month' }}</p>
            <p>First licence and hosting period: £{{ number_format(($offer['software_amount_minor']+$offer['hosting_first_period_pence'])/100,2) }}</p>
        @endif
        <p class="muted">Original setup snapshot, not a payment or current invoice. Later changes to hosting terms appear in Hosting subscriptions.</p>
    </details>
@endif
<ul class="workspace-checklist">
<li>Software licence <span class="workspace-status {{ $organisation->licence?->isActive()?'ready':'todo' }}">{{ $organisation->licence?->isActive()?'Active':'Needs attention' }}</span></li>
@if($site->remote_server_id)
<li>Dedicated installation <a href="{{ route('platform.remote.index') }}">Manage remote server</a></li>
@else
<li>Domain ownership <span class="workspace-status {{ $site->domain_verified_at?'ready':'todo' }}">{{ $site->domain_verified_at?'Verified':'Verify DNS below' }}</span></li>
<li>Website activation <span class="workspace-status {{ $site->active?'ready':'todo' }}">{{ $site->active?'Active':'Activate below' }}</span></li>
<li>Publisher owner <span class="workspace-status {{ $site->members->where('pivot.role','owner')->whereNull('suspended_at')->count()?'ready':'todo' }}">{{ $site->members->where('pivot.role','owner')->whereNull('suspended_at')->count()?'Assigned':'Create owner below' }}</span></li>
<li>Media storage <span>@if(!config('remote.mode') && empty($site->publisher_profile['media_storage_uuid']))<a href="{{ route('platform.cloudStorage.index',['website'=>$site->id]) }}">Create media bucket</a> · @endif<a href="{{ route('platform.publisherStorage.show',$site->id) }}">{{ !empty($site->publisher_profile['media_storage_uuid'])?'Dedicated bucket configured':'Storage settings' }}</a></span></li>
@unless(config('remote.mode'))
<li>Hosting subscription <a href="{{ route('platform.hosting.commercial',['website'=>$site->id]) }}">{{ isset($hostingContracts[$site->id])?'Review hosting terms':'Assign hosting terms' }}</a></li>
<li>Original media quota <a href="{{ route('platform.hosting.index',['website'=>$site->id]) }}">{{ isset($site->publisher_profile['storage_hard_gib'])?$site->publisher_profile['storage_hard_gib'].' GiB configured':'Review quota' }}</a></li>
@endunless
@endif
</ul>
<div class="workspace-actions">@if($site->active&&!$site->remote_server_id)<a class="workspace-button secondary" href="https://{{ $site->domain }}" target="_blank" rel="noopener">View website</a><a class="workspace-button secondary" href="https://{{ $site->domain }}/newsroom" target="_blank" rel="noopener">Open newsroom</a>@endif
@unless(config('remote.mode'))<a class="workspace-button secondary" href="{{ route('platform.globalAi.index') }}">AI settings</a>@endunless</div>
</div>
@endforeach
</section>
<section class="panel"><h2>Customer account</h2>
@if($linkedCustomer)
<p><strong>{{ $linkedCustomer->name }}</strong> · {{ $linkedCustomer->email }} · Customer #{{ $linkedCustomer->id }}</p>
<p>{{ !$linkedCustomer->active?'Disabled':($linkedCustomer->setup_hash?'Setup pending':(\App\Commercial\CustomerSecurity::verified($linkedCustomer)?'Ready':'Email verification pending')) }}</p>
<p class="muted">The customer manages hosting, billing and domains from their dashboard. The matching newsroom owner can open this publication without a separate password.</p>
@else
<p>No commercial customer is linked yet. For existing publishers, confirm the correct primary owner in Owner management below before creating or linking the customer account.</p>
@endif
<p><a href="https://{{ config('lnn.platform_host') }}/platform-admin/customer/login">Customer sign-in</a> · <a href="{{ route('platform.commercial.index') }}">Manage commercial accounts</a></p></section>
<section class="panel"><details @if($errors->any()) open @endif><summary>Publisher information</summary><p class="muted">Manage the publisher account, website and owner details here. The internal slug is stable: <code>{{ $organisation->slug }}</code>.</p><form method="post" action="{{ route('platform.organisation.rename',$organisation) }}">@csrf<label>Organisation / publisher name<input name="name" value="{{ $organisation->name }}" required></label><button>Save publisher name</button></form></details></section>
@php
    $lic = $organisation->licence;
@endphp
@if($lic)<section class="panel"><h2>Licence</h2><p>{{ ucfirst($lic->kind) }} · {{ $lic->plan->name }} · {{ $lic->isActive()?'Active':'Inactive' }}</p><p class="muted">AI billing: {{ $lic->ai_mode }}. Hosting and update dates are informational only. Licence type and purchased plan cannot be changed here.</p>
<details @if($errors->any()) open @endif><summary>Edit licence settings</summary><form action="{{ route('platform.licence.update',$organisation) }}" method="post">@csrf<div class="fields"><label>Status<select name="status"><option value="active" @selected($lic->status==='active')>Active</option><option value="suspended" @selected($lic->status==='suspended')>Suspended</option></select></label>
@if($lic->kind==='subscription')<label>Subscription end date<input type="date" name="ends_at" value="{{ $lic->ends_at?->format('Y-m-d') }}" required></label>@endif

<label>Hosting until<input type="date" name="hosting_until" value="{{ $lic->hosting_until?->format('Y-m-d') }}"></label><label>Updates until<input type="date" name="updates_until" value="{{ $lic->updates_until?->format('Y-m-d') }}"></label></div><label>Reason for change<input name="reason" required maxlength="500"></label><button>Save licence</button></form></details></section>@endif

<section class="panel"><h2>Websites</h2><p class="muted">Add the unique TXT record shown below in the domain's DNS settings. Verify ownership here, then configure TLS before activation.</p>
@foreach($organisation->websites as $site)
@if($site->remote_server_id)
<div class="site-row"><div><strong>{{ $site->name }}</strong><small>{{ $site->domain }} · Remote installation</small><p>Assigned server: {{ $site->remoteServer?->name??'Unavailable' }}</p><p>Last check-in: {{ $site->remoteServer?->last_seen_at?->diffForHumans()??'Not connected' }}</p><p>Manage the website, branding, owner, storage destinations and WordPress import on the remote installation. The central record controls the licence; it does not serve this website.</p><a href="{{ route('platform.remote.index') }}">Remote server management</a></div></div>
@else
<div class="site-row"><div><strong>{{ $site->name }}</strong><small>{{ $site->domain }} · {{ $site->active?'Active':'Inactive' }}</small>@if(\App\Tenancy\PlatformDomains::managed($site->domain))<p>Platform-managed subdomain. Configure wildcard DNS and TLS before activating.</p>@else<p>TXT name: <code>_news-platform.{{ $site->domain }}</code></p><p>Value: <code>news-platform={{ $site->domain_token }}</code></p><p>{{ $site->domain_verified_at?'Verified '.$site->domain_verified_at:'Not DNS verified' }}</p><form method="post" action="{{ route('platform.sites.verify',[$organisation,$site->id]) }}">@csrf<button type="submit" class="secondary">Check DNS</button></form>@endif
</div><form method="post" action="{{ route('platform.sites.status',[$organisation,$site->id]) }}">@csrf<input type="hidden" name="active" value="{{ $site->active?0:1 }}">@unless($site->active)<label class="check"><input type="checkbox" name="verified" value="1" required> I have configured HTTPS (TLS) for this website</label>@endunless
<button class="secondary">{{ $site->active?'Deactivate':'Activate website' }}</button></form></div><details @if($errors->any()) open @endif><summary>Edit website information</summary><form method="post" action="{{ route('platform.sites.profile',[$organisation,$site->id],false) }}">@csrf<div class="fields"><label>Website name<input name="name" required maxlength="150" value="{{ $site->name }}"></label><label>Tagline<input name="tagline" maxlength="255" value="{{ $site->tagline }}"></label>@php
    $profile = $site->publisher_profile ?? [];
@endphp
<label>Legal publisher name<input name="legal_name" maxlength="255" value="{{ $profile['legal_name']??'' }}"></label><label>Registration number<input name="registration_number" maxlength="100" value="{{ $profile['registration_number']??'' }}"></label><label>Public contact email<input type="email" name="contact_email" maxlength="254" value="{{ $profile['contact_email']??'' }}"></label><label>Public telephone<input name="contact_phone" maxlength="60" value="{{ $profile['contact_phone']??'' }}"></label><label>Public business address<textarea name="contact_address" maxlength="1000" rows="3">{{ $profile['contact_address']??'' }}</textarea></label></div><button>Save website information</button><p class="muted">Domain ownership and published branding are managed separately.</p></form></details>@include('platform.pending-domain',['pendingDomain'=>$pendingDomains->get($site->id),'domainOperation'=>$domainOperations->get($site->id)])
@include('platform.www-alias',['wwwAlias'=>$wwwAliases->get($site->id),'activeCutover'=>$activeCutovers->get($site->id)])
@include('platform.domain-operations',['domainOperation'=>$domainOperations->get($site->id)])
<details @if($errors->any()) open @endif><summary>Change website domain</summary><p class="muted">Deactivate the website first. Changing the domain retains its articles and users, but resets domain verification and requires DNS/TLS setup. The old host stops serving this website.</p><form method="post" action="{{ route('platform.sites.domain',[$organisation,$site->id],false) }}">@csrf<label>Website domain<input name="domain" required maxlength="253" value="{{ $site->domain }}" @disabled($site->active)></label><label class="check"><input type="checkbox" name="confirm_domain_change" value="1" required @disabled($site->active)> Confirm domain change and re-verification</label><button @disabled($site->active)>Save new domain</button></form></details><details @if($errors->any()) open @endif><summary>Website &amp; CMS branding</summary>
@php
 $brand=app(\App\Editorial\PublisherBranding::class)->settings($site);
 $brandingRevision=app(\App\Tenancy\CurrentSite::class)->run($site,fn()=>\App\Models\WebsiteDesign::first()?->revision??0);
@endphp
@if($brand['logo_id'])<p><img src="{{ route('platform.sites.brandingLogo',[$organisation,$site->id],false) }}?v={{ $brandingRevision }}" alt="{{ $site->name }} logo" style="max-width:180px;max-height:90px;object-fit:contain"></p>@endif

<form method="post" enctype="multipart/form-data" action="{{ route('platform.sites.branding',[$organisation,$site->id],false) }}">@csrf
<input type="hidden" name="branding_revision" value="{{ $brandingRevision }}">
@include('platform.branding-fields',['brand'=>$brand])
@if($brand['logo_id'])<label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove current logo (use website name instead)</label>@endif

<button>Save and publish branding</button>
<p class="muted">Only branding changes are published; unpublished layout edits remain drafts.</p></form></details>
<p><a href="{{ route('platform.publisherStorage.show',$site->id) }}">Media &amp; backup destinations</a></p>@include('platform.owner-management',['site'=>$site])
@if(!config('remote.mode')&&!$site->active&&$organisation->websites->count()===1&&count($relocationServers))
<details @if($errors->any()) open @endif><summary>Relocate to dedicated server</summary><p class="muted">Export this inactive publisher using platform:tenant-export, transfer the encrypted snapshot privately, and restore/verify on an empty dedicated destination. This action only changes the central assignment after your attestation; it never deletes the original data or transfers files.</p>
<form method="post" action="{{ route('platform.remote.relocate',[$organisation,$site->id]) }}">@csrf<label>Destination<select name="remote_server_id" required>@foreach($relocationServers as $server)<option value="{{ $server->id }}">{{ $server->name }}</option>@endforeach
</select></label><label>Type exact domain<input name="domain" required></label><label>Verified manifest SHA-256<input name="manifest_sha" pattern="[a-f0-9]{64}" required></label><label class="check"><input type="checkbox" name="confirm" value="1" required> Source frozen; destination restored and reconciled; DNS/TLS cutover approved</label><button>Assign restored installation</button></form></details>
@endif
@endif
@endforeach
@if(!config('remote.mode')&&!$organisation->websites->contains(fn($site)=>$site->remote_server_id!==null))
<details @if($errors->any()) open @endif><summary>Add another website</summary><form method="post" enctype="multipart/form-data" action="{{ route('platform.sites.create',$organisation) }}">@csrf<div class="fields"><label>Website name<input name="name" required></label><label>Domain<input name="domain" @unless(config('lnn.publisher_base_domain')) required @endunless placeholder="Custom domain or managed subdomain"></label></div>@include('platform.branding-fields',['brand'=>null])<button>Add inactive website</button></form></details>@endif
</section>
<section class="panel"><h2>AI usage this month</h2>@include('platform.usage')</section>
@endsection
