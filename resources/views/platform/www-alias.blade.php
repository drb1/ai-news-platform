@php
    $isCustomerDomain = $customerDomain ?? false;
    $wwwEligible = $isCustomerDomain ? isset($domainTargets['rollback']) : ($activeCutover && $activeCutover->canonical_hostname === $site->domain);
@endphp
@if(!config('remote.mode') && !$site->remote_server_id && ($wwwAlias || ($wwwEligible && $site->active && $site->domain_verified_at && !str_starts_with($site->domain,'www.'))))
<details @if($wwwAlias || $errors->has('www_alias')) open @endif>
    <summary>Optional www alias</summary>
    <p class="muted">Connect the www hostname as a public redirect to the verified external canonical website. The canonical domain does not change.</p>
    @if($wwwAlias)
        <p>Alias: <strong>{{ $wwwAlias->hostname }}</strong> → {{ $wwwAlias->canonical_hostname }}</p>
        <p>Status: {{ ucfirst($wwwAlias->www_state) }}</p>
        <p>Last verified: {{ $wwwAlias->www_verified_at ?: 'Not yet verified' }}</p>
        @if($wwwAlias->www_state !== 'disabled')
            <div class="fields">
                <label>DNS record name<input readonly value="{{ $wwwAlias->hostname }}"></label>
                <label>CNAME alternative<input readonly value="{{ $wwwAlias->canonical_hostname }}"></label>
                <label>A record name<input readonly value="{{ $wwwAlias->hostname }}"></label>
                <label>A record value<input readonly value="{{ $domainOrigin ?: 'Ask the platform operator for the verified origin IPv4' }}"></label>
            </div>
            <p class="muted">Use either a DNS-only A record or a CNAME to the exact canonical hostname, not both. Keep the primary domain ownership TXT record. For an ordinary www child, no additional TXT is required. Approve Connect and verify www in Domain status &amp; management when DNS is ready.</p>
            <details><summary>Separate ownership proof (delegated www or primary ownership unavailable)</summary>
                <div class="fields">
                    <label>TXT record name<input readonly value="_news-platform.{{ $wwwAlias->hostname }}"></label>
                    <label>TXT record value<input readonly value="news-platform={{ $wwwAlias->www_token }}"></label>
                </div>
                <p class="muted">Use this fallback with a direct A record when separate www ownership must be verified.</p>
            </details>
        @endif
        <p class="muted">Disconnection and reservation release are available in Domain status &amp; management. Emergency primary-domain rollback disables this redirect automatically and retains the reservation until the operator verifies route cleanup.</p>
    @else
        <form method="post" action="{{ $isCustomerDomain ? route('platform.customer.publisher.domains.action',$site->id,false) : route('platform.sites.www.request',[$organisation,$site->id],false) }}">
            @csrf
            @if($isCustomerDomain)<input type="hidden" name="action" value="prepare_www">@endif
            <label class="check"><input type="checkbox" name="confirm" value="1" required> Reserve www.{{ $site->domain }} as an optional redirect</label>
            <button type="submit">Prepare www alias</button>
        </form>
    @endif
</details>
@endif
