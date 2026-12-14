@extends('customer.layout')
@section('content')
<h1>Domains</h1>
<p><a href="{{ route('platform.customer.index') }}">Back to My websites</a></p>
<section class="card">
    <h2>{{ $site->name }}</h2>
    <p>Current website: <strong>{{ $site->domain }}</strong></p>
    @if($site->active)
        <p><a href="https://{{ $site->domain }}" target="_blank" rel="noopener">Visit website</a> · <a href="{{ route('platform.customer.publisher.domains',$site->id) }}">Refresh domain status</a></p>
        @include('platform.pending-domain',['customerDomain'=>true])
        @include('platform.www-alias',['customerDomain'=>true])
        @include('platform.domain-operations',['customerDomain'=>true])
    @else
        <p>Your website must be active before connecting a custom domain. Review your subscription or contact support.</p>
    @endif
</section>
@endsection
