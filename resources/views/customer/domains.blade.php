@extends('customer.layout')
@section('content')
<h1>Domains</h1>
<p><a href="{{ route('platform.customer.index') }}">Back to My websites</a></p>
<section class="card">
    <h2>{{ $site->name }}</h2>
    <p>Current website: <strong>{{ $site->domain }}</strong></p>
    @if($site->active)
        <p><a href="https://{{ $site->domain }}" target="_blank" rel="noopener">Visit website</a></p>
        @if($pendingDomain && $domainOperation?->state==='waiting_dns')
            <form method="post" action="{{ route('platform.customer.publisher.domains.refresh',$site->id) }}">
                @csrf
                <input type="hidden" name="request_id" value="{{ $pendingDomain->id }}">
                <button type="submit">Refresh domain status</button>
            </form>
            <p class="muted">Requests a fresh automatic check. DNS, HTTPS and activation are processed by the host worker; repeated requests are rate-limited.</p>
        @else
            <p><a href="{{ route('platform.customer.publisher.domains',$site->id) }}">Refresh domain status</a></p>
        @endif
        @include('platform.pending-domain',['customerDomain'=>true])
        @include('platform.www-alias',['customerDomain'=>true])
        @include('platform.domain-operations',['customerDomain'=>true])
    @else
        <p>Your website must be active before connecting a custom domain. Review your subscription or contact support.</p>
    @endif
</section>
@endsection
