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
        @php
            $checkMessages = [
                'OWNERSHIP_PENDING'=>'TXT ownership check pending.',
                'OWNERSHIP_VERIFIED'=>'TXT ownership verified; checking destination and HTTPS.',
                'OWNERSHIP_TXT_MISSING'=>'The required TXT value was not found. Check the exact name and value above.',
                'DNS_LOOKUP_FAILED'=>'DNS resolver did not respond reliably. Automatic retry scheduled.',
                'IPV4_MISSING'=>'No IPv4 A record was found.',
                'IPV6_REVIEW_REQUIRED'=>'Remove conflicting AAAA records or contact support.',
                'ORIGIN_MISMATCH'=>'The A record must point only to the origin IPv4 above.',
                'DNS_READY'=>'DNS records match; HTTPS verification is pending.',
                'TLS_PENDING'=>'DNS matched, but strict HTTPS verification is pending. Certificate provisioning can take several attempts.',
                'TLS_READY'=>'DNS and HTTPS verified. Waiting for automatic publication.',
                'ACTIVATION_RECHECK_FAILED'=>'The final verification before publication failed. The existing site is unchanged; the worker will retry.',
                'ROUTING_REVIEW_REQUIRED'=>'Routing needs operator review or another routing operation is in progress.',
                'REQUEST_CHANGED'=>'The connection changed during verification.',
                'REQUEST_EXPIRED'=>'The connection expired.',
                'SITE_CHANGED'=>'The publisher state changed; contact support.',
                'HOSTNAME_CONFLICT'=>'The hostname is already assigned; contact support.',
                'OWNERSHIP_NOT_VERIFIED'=>'TXT ownership has not been verified.',
                'INVALID_HOSTNAME'=>'The requested hostname is invalid.',
                'PROBE_RETRY_REQUIRED'=>'HTTPS or routing verification did not complete. Automatic retry scheduled.',
                'RETRY_REQUIRED'=>'A verification attempt could not complete. Automatic retry scheduled.',
            ];
        @endphp
        @if($pendingDomain->last_checked_at)
            <p><strong>Latest verification:</strong> {{ $checkMessages[$pendingDomain->last_check_status] ?? 'Checking DNS and HTTPS.' }}</p>
            <p>Last checked: {{ $pendingDomain->last_checked_at }} (server time)</p>
            @if($pendingDomain->next_check_at)
                <p>Scheduled retry: {{ $pendingDomain->next_check_at }} (server time). An eligible refresh may bring this forward.</p>
            @endif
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
