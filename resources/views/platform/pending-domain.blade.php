@if(!config('remote.mode') && !$site->remote_server_id && ($pendingDomain || ($site->active && $site->domain_verified_at && \App\Tenancy\PlatformDomains::managed($site->domain))))
<details @if($pendingDomain || $errors->has('hostname')) open @endif>
    <summary>Connect an external domain</summary>
    <p class="muted">Prepare a custom hostname while keeping the current website active. DNS and HTTPS verification do not change the live domain.</p>
    @if($pendingDomain)
        <p>Current website: <strong>{{ $site->domain }}</strong></p>
        <p>Requested hostname: <strong>{{ $pendingDomain->hostname }}</strong></p>
        <p>Request expires: {{ $pendingDomain->expires_at }}</p>
        <div class="fields">
            <label>TXT record name<input readonly value="_news-platform.{{ $pendingDomain->hostname }}"></label>
            <label>TXT record value<input readonly value="news-platform={{ $pendingDomain->verification_token }}"></label>
            <label>A record name<input readonly value="{{ $pendingDomain->hostname }}"></label>
            <label>A record value<input readonly value="{{ $domainOrigin ?: 'Ask the platform operator for the verified origin IPv4' }}"></label>
        </div>
        <p class="muted">Use DNS-only records. Remove conflicting A or AAAA records for the requested hostname before verification. Do not change DNS for a live commercial site until you have an approved migration plan.</p>
        <p>Ownership: {{ $pendingDomain->ownership_verified_at ? 'Previously verified' : 'Awaiting TXT record' }}</p>
        <p>HTTPS: {{ $pendingDomain->tls_verified_at && \Illuminate\Support\Carbon::parse($pendingDomain->tls_verified_at)->addMinutes(10)->isFuture() ? 'Recently probed; fresh DNS and HTTPS checks required for activation' : 'Awaiting a fresh successful probe' }}</p>
        <form method="post" action="{{ route('platform.sites.pending.verify',[$organisation,$site->id],false) }}">
            @csrf
            <button type="submit" class="secondary" @disabled(!$site->active)>Check TXT ownership</button>
        </form>
        <form method="post" action="{{ route('platform.sites.pending.cancel',[$organisation,$site->id],false) }}">
            @csrf
            <input type="hidden" name="request_id" value="{{ $pendingDomain->id }}">
            <label class="check"><input type="checkbox" name="confirm" value="1" required> Cancel this pending request without changing the current website</label>
            <button type="submit" class="secondary">Cancel pending domain</button>
        </form>
    @else
        <form method="post" action="{{ route('platform.sites.pending.request',[$organisation,$site->id],false) }}">
            @csrf
            <label>External hostname<input name="hostname" required maxlength="238" placeholder="your-news-domain.com"></label>
            <label class="check"><input type="checkbox" name="confirm" value="1" required> Prepare this domain without changing the current website</label>
            <button type="submit">Prepare domain</button>
        </form>
    @endif
    <p class="muted">Canonical activation requires the platform operator. An optional www alias can be prepared after the external canonical domain is active.</p>
</details>
@endif
