@if(!config('remote.mode') && !$site->remote_server_id)
@php
    $domainTargets = app(\App\Tenancy\PublisherDomainOperations::class)->targets($site);
    $operationBusy = $domainOperation && in_array($domainOperation->state,\App\Tenancy\PublisherDomainOperations::BUSY,true);
    $operationLabels = ['activate'=>'Publish on custom domain','rollback'=>'Restore previous managed domain','release'=>'Release retired domain reservations','www_connect'=>'Connect and verify www','www_disconnect'=>'Disconnect www','www_release'=>'Release www reservation'];
@endphp
<details @if($domainOperation || $domainTargets || $errors->has('domain_operation')) open @endif>
    <summary>Domain publication &amp; recovery</summary>
    <p>Current canonical website: <strong>{{ $site->domain }}</strong></p>
    <p class="muted">Approve an operation here. The central host worker performs existing DNS, HTTPS, routing and recovery checks asynchronously. Refresh this page to see the result.</p>
    @if(!config('custom-domain-management.cutover_enabled'))
        <p class="muted">New domain publication is disabled in the installation configuration. Recovery remains available.</p>
    @elseif(!$domainOrigin)
        <p class="muted">The central public origin IPv4 must be configured before publication.</p>
    @endif
    @if($domainOperation)
        <p><strong>{{ $operationLabels[$domainOperation->action] ?? $domainOperation->action }}</strong> · {{ $domainOperation->hostname }}</p>
        <p>Status: <strong>{{ ucfirst($domainOperation->state) }}</strong> @if($domainOperation->result) · {{ str_replace('_',' ',$domainOperation->result) }} @endif</p>
        @if($domainOperation->state==='queued')
            <p class="muted">Awaiting the host worker. This approval expires at {{ $domainOperation->expires_at }}.</p>
        @elseif($domainOperation->state==='running')
            <p class="muted">Do not change domain records during this operation. An interrupted or ambiguous operation needs state reconciliation before retrying.</p>
        @elseif($domainOperation->state==='review')
            <p class="muted">Verification failed or the operation changed. Inspect the current domain, DNS and HTTPS status before submitting a new approval. Uncertain recovery journals remain protected on the host.</p>
        @elseif($domainOperation->state==='succeeded')
            <p class="muted">Host verification completed. Check the public site and integrations before announcing the launch.</p>
        @endif
        @if(in_array($domainOperation->state,['queued','review'],true))
            <form method="post" action="{{ route('platform.sites.domain.operation',[$organisation,$site->id],false) }}">
                @csrf
                <input type="hidden" name="action" value="dismiss">
                <input type="hidden" name="target_id" value="{{ $domainOperation->operation_key }}">
                <label class="check"><input type="checkbox" name="confirm" value="1" required> {{ $domainOperation->state==='queued'?'Cancel this unstarted approval':'I reviewed the result and current website state' }}</label>
                <button type="submit" class="secondary">{{ $domainOperation->state==='queued'?'Cancel approval':'Dismiss reviewed operation' }}</button>
            </form>
        @endif
    @endif
    @unless($operationBusy)
        @forelse($domainTargets as $action=>$target)
            <form method="post" action="{{ route('platform.sites.domain.operation',[$organisation,$site->id],false) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $action }}">
                <input type="hidden" name="target_id" value="{{ $target['target_id'] }}">
                <input type="hidden" name="hostname" value="{{ $target['hostname'] }}">
                <label>{{ $operationLabels[$action] }} — {{ $target['hostname'] }}
                    <input name="confirm_hostname" required maxlength="253" autocomplete="off" placeholder="{{ $target['hostname'] }}">
                </label>
                @if($action==='activate')
                    <p class="muted">Confirm the final content sync, verified backup, maintenance window, DNS destination and rollback plan first. Activation is refused unless fresh host checks pass. Search indexing stays disabled until reviewed.</p>
                @elseif($action==='rollback')
                    <p class="muted">Restore the previous managed hostname and disable external redirects. Retain reservations until safe cleanup.</p>
                @endif
                <label class="check"><input type="checkbox" name="confirm" value="1" required> Approve this exact operation</label>
                <button type="submit">{{ $operationLabels[$action] }}</button>
            </form>
        @empty
            <p class="muted">No domain operation is available for the current state. Prepare and verify an external hostname first.</p>
        @endforelse
    @endunless
</details>
@endif
