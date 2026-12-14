@if(!config('remote.mode') && !$site->remote_server_id)
@php
    $domainService = app(\App\Tenancy\PublisherDomainOperations::class);
    $domainTargets = $domainService->targets($site);
    $isCustomerDomain = $customerDomain ?? false;
    $domainActionUrl = $isCustomerDomain ? route('platform.customer.publisher.domains.action',$site->id,false) : route('platform.sites.domain.operation',[$organisation,$site->id],false);
    $launchStatus = $isCustomerDomain ? ['import_in_progress'=>\App\Tenancy\PublisherDomainOperations::importInProgress($site->id)] : $domainService->launchStatus($site);
    $operationBusy = $domainOperation && in_array($domainOperation->state,\App\Tenancy\PublisherDomainOperations::BUSY,true);
    $operationLabels = ['activate'=>'Publish on custom domain','rollback'=>'Restore previous managed domain','release'=>'Release retired domain reservations','www_connect'=>'Connect and verify www','www_disconnect'=>'Disconnect www','www_release'=>'Release www reservation'];
@endphp
<details @if($domainOperation || $domainTargets || $errors->has('domain_operation')) open @endif>
    <summary>Domain status &amp; management</summary>
    <p>Current canonical website: <strong>{{ $site->domain }}</strong></p>
    <p class="muted">The platform handles DNS, HTTPS and routing automatically. Refresh this page to see the result.</p>
    @unless($isCustomerDomain)
    <p>Content: {{ $launchStatus['published'] }} published / {{ $launchStatus['total'] }} total articles. WordPress import: {{ $launchStatus['import_in_progress']?'In progress — finish before publication':'No active import' }}.</p>
    <p>Most recent off-site-verified host backup: {{ $launchStatus['backup']?->captured_at ?? 'No verified backup recorded' }}. <a href="{{ route('platform.hosting.operations') }}">Review backup and hosting operations</a>.</p>
    @if($site->active)<p><a href="https://{{ $site->domain }}/newsroom/wordpress-import/transfer" target="_blank" rel="noopener">Open existing WordPress transfer wizard (publisher owner sign-in)</a>.</p>@endif
    @endunless
    @if(!config('custom-domain-management.cutover_enabled'))
        <p class="muted">New domain publication is disabled in the installation configuration. Recovery remains available.</p>
    @elseif(!$domainOrigin)
        <p class="muted">The central public origin IPv4 must be configured before publication.</p>
    @endif
    @if($domainOperation)
        <p><strong>{{ $operationLabels[$domainOperation->action] ?? $domainOperation->action }}</strong> · {{ $domainOperation->hostname }}</p>
        <p>Status: <strong>{{ $domainOperation->state==='waiting_dns'?'Waiting for DNS / HTTPS':ucfirst($domainOperation->state) }}</strong> @if($domainOperation->result) @unless($isCustomerDomain) · {{ str_replace('_',' ',$domainOperation->result) }} @endunless @endif</p>
        @if($domainOperation->state==='waiting_dns')
            <p class="muted">Waiting for DNS propagation and HTTPS verification. No additional approval is required.</p>
        @elseif($domainOperation->state==='queued')
            <p class="muted">Awaiting the host worker. This approval expires at {{ $domainOperation->expires_at }}.</p>
        @elseif($domainOperation->state==='running')
            <p class="muted">Do not change domain records during this operation. An interrupted or ambiguous operation needs state reconciliation before retrying.</p>
        @elseif($domainOperation->state==='review')
            <p class="muted">Verification failed or the operation changed. {{ $isCustomerDomain?'Check the domain records. If the operation started, contact support before attempting another change.':'Inspect the current domain, DNS and HTTPS status before submitting a new approval. Uncertain recovery journals remain protected on the host.' }}</p>
        @elseif($domainOperation->state==='succeeded')
            <p class="muted">Host verification completed. Check the public site and integrations before announcing the launch.</p>
        @endif
        @if(in_array($domainOperation->state,['queued','review'],true) && (!$isCustomerDomain || $domainOperation->state==='queued' || !$domainOperation->started_at))
            <form method="post" action="{{ $domainActionUrl }}">
                @csrf
                <input type="hidden" name="action" value="dismiss">
                <input type="hidden" name="target_id" value="{{ $domainOperation->operation_key }}">
                <label class="check"><input type="checkbox" name="confirm" value="1" required> {{ $domainOperation->state==='queued'?'Cancel this unstarted approval':'I reviewed the result and current website state' }}</label>
                <button type="submit" class="secondary">{{ $domainOperation->state==='queued'?'Cancel approval':'Dismiss reviewed operation' }}</button>
            </form>
        @endif
    @endif
    @unless($operationBusy)
        @forelse(array_diff_key($domainTargets,['activate'=>true]) as $action=>$target)
            <form method="post" action="{{ $domainActionUrl }}">
                @csrf
                <input type="hidden" name="action" value="{{ $action }}">
                <input type="hidden" name="target_id" value="{{ $target['target_id'] }}">
                <input type="hidden" name="hostname" value="{{ $target['hostname'] }}">
                <label>{{ $operationLabels[$action] }} — {{ $target['hostname'] }}
                    <input name="confirm_hostname" required maxlength="253" autocomplete="off" placeholder="{{ $target['hostname'] }}">
                </label>
                @if($action==='rollback')
                    <p class="muted">Restore the previous managed hostname and disable external redirects. Retain reservations until safe cleanup.</p>
                @endif
                <label class="check"><input type="checkbox" name="confirm" value="1" required> Approve this exact operation</label>
                <button type="submit">{{ $operationLabels[$action] }}</button>
            </form>
        @empty
            <p class="muted">Connect a custom domain above. Normal connections activate automatically.</p>
        @endforelse
        @if(isset($domainTargets['rollback']))
            <p>Search indexing: {{ $site->search_indexing?'Enabled':'Disabled' }}. {{ config('lnn.deployment_role')!=='production'?'This installation is not in production indexing mode.':'' }}</p>
            @if($site->search_indexing || (config('lnn.deployment_role')==='production' && app()->environment('production') && $domainOperation?->state==='succeeded' && !$launchStatus['import_in_progress']))
                <form method="post" action="{{ $domainActionUrl }}">
                    @csrf
                    <input type="hidden" name="action" value="{{ $site->search_indexing?'indexing_disable':'indexing_enable' }}">
                    <input type="hidden" name="target_id" value="indexing">
                    <input type="hidden" name="hostname" value="{{ $site->domain }}">
                    <label>Confirm {{ $site->domain }}<input name="confirm_hostname" required placeholder="{{ $site->domain }}"></label>
                    <label class="check"><input type="checkbox" name="confirm" value="1" required> {{ $site->search_indexing?'Disable search indexing':'I verified public content, canonical URLs, integrations and launch readiness' }}</label>
                    <button type="submit" class="secondary">{{ $site->search_indexing?'Disable indexing':'Enable indexing' }}</button>
                </form>
            @endif
        @endif
    @endunless
</details>
@endif
