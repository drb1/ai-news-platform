@php
    $isCustomerDomain = $customerDomain ?? false;
    $connectionOperation = $domainOperation ?? null;
    $connectionBusy = $connectionOperation && in_array($connectionOperation->state,\App\Tenancy\PublisherDomainOperations::BUSY,true);
    $canConnect = config('custom-domain-management.cutover_enabled') && $domainOrigin;
    $connectUrl = $isCustomerDomain ? route('platform.customer.publisher.domains.action',$site->id,false) : route('platform.sites.pending.request',[$organisation,$site->id],false);
    $cancelUrl = $isCustomerDomain ? $connectUrl : route('platform.sites.pending.cancel',[$organisation,$site->id],false);
@endphp
@if(!config('remote.mode') && !$site->remote_server_id && ($pendingDomain || ($site->active && $site->domain_verified_at && \App\Tenancy\PlatformDomains::managed($site->domain))))
<details @if($pendingDomain || $errors->any()) open @endif>
    <summary>Connect a custom domain</summary>
    <p class="muted">Connect a domain you own. Your current website stays active until ownership, DNS and HTTPS checks pass. The platform then connects the new address automatically.</p>
    @if($pendingDomain)
        <p>Current website: <strong>{{ $site->domain }}</strong></p>
        <p>Requested hostname: <strong>{{ $pendingDomain->hostname }}</strong></p>
        <p>Connection expires: {{ $pendingDomain->expires_at }}</p>
        <div class="fields">
            <label>TXT record name<input readonly value="_news-platform.{{ $pendingDomain->hostname }}"></label>
            <label>TXT record value<input readonly value="news-platform={{ $pendingDomain->verification_token }}"></label>
            <label>A record name<input readonly value="{{ $pendingDomain->hostname }}"></label>
            <label>A record value<input readonly value="{{ $domainOrigin ?: 'Contact support for the origin IPv4' }}"></label>
        </div>
        <p class="muted">Use DNS-only records and remove conflicting A or AAAA records for this hostname. For a domain already serving a website, finish the content migration and backup before changing DNS; a DNS and certificate transition can cause a temporary interruption.</p>
        @if($pendingDomain->refresh_requested_at)
            <p>Last requested refresh: {{ $pendingDomain->refresh_requested_at }} (server time)</p>
        @endif
        <p>Ownership: {{ $pendingDomain->ownership_verified_at ? 'Previously verified' : 'Waiting for the TXT record' }}</p>
        <p>HTTPS: {{ $pendingDomain->tls_verified_at && \Illuminate\Support\Carbon::parse($pendingDomain->tls_verified_at)->addMinutes(10)->isFuture() ? 'Recently verified' : 'Waiting for DNS / certificate' }}</p>
        @if($connectionOperation?->state==='waiting_dns')
            <p><strong>Connection requested.</strong> DNS propagation and certificate provisioning are checked automatically. @if($isCustomerDomain)Use Refresh domain status to request another check. @else Refresh this page for the latest status. @endif</p>
        @elseif(!$connectionBusy && $canConnect)
            <form method="post" action="{{ $connectUrl }}">
                @csrf
                <input type="hidden" name="{{ $isCustomerDomain?'action':'auto_connect' }}" value="{{ $isCustomerDomain?'connect':'1' }}">
                <input type="hidden" name="hostname" value="{{ $pendingDomain->hostname }}">
                <label class="check"><input type="checkbox" name="confirm" value="1" required> Connect this hostname automatically once it is verified</label>
                <button type="submit">Connect domain</button>
            </form>
        @endif
        @if(!$connectionBusy || $connectionOperation?->state==='waiting_dns' || ($connectionOperation?->state==='review' && !$connectionOperation->started_at))
            <form method="post" action="{{ $cancelUrl }}">
                @csrf
                @if($isCustomerDomain)<input type="hidden" name="action" value="cancel">@endif
                <input type="hidden" name="{{ $isCustomerDomain?'target_id':'request_id' }}" value="{{ $pendingDomain->id }}">
                <label class="check"><input type="checkbox" name="confirm" value="1" required> Cancel this connection without changing the current website</label>
                <button type="submit" class="secondary">Cancel connection</button>
            </form>
        @endif
    @elseif($canConnect && !$connectionBusy)
        <form method="post" action="{{ $connectUrl }}">
            @csrf
            <input type="hidden" name="{{ $isCustomerDomain?'action':'auto_connect' }}" value="{{ $isCustomerDomain?'connect':'1' }}">
            <label>Custom hostname<input name="hostname" required maxlength="238" placeholder="your-news-domain.com"></label>
            <label class="check"><input type="checkbox" name="confirm" value="1" required> I own this domain and want it connected automatically after DNS and HTTPS verification</label>
            <button type="submit">Connect domain</button>
        </form>
    @else
        <p class="muted">Custom domain connection is currently unavailable. Your managed website is unchanged.</p>
    @endif
</details>
@endif
