@extends('customer.layout')
@section('content')
<h1>Service agreements and service incidents</h1>
@if($agreement)<section class="card"><h2>Version {{ $agreement->version }}</h2><p style="white-space:pre-wrap">{{ $agreement->body }}</p>@if($agreement->sla_basis_points!==null)<p>Published SLA target: {{ number_format($agreement->sla_basis_points/100,2) }}%</p>@endif<form method="post" action="{{ route('platform.customer.agreements.accept') }}">@csrf<input type="hidden" name="agreement" value="{{ $agreement->id }}"><label><input type="checkbox" name="confirmed" value="1" required> I accept this version of the agreement.</label><button>Record acceptance</button></form></section>@else<p>No agreement published.</p>@endif
<section class="card"><h2>Acceptance history</h2>@foreach($accepted as $a)<p>{{ $a->version }} — {{ $a->accepted_at }}</p>@endforeach {{ $accepted->links() }}</section>
<section class="card"><h2>Recorded incidents</h2><p>Operator-recorded incidents; not an independently measured uptime percentage.</p>@forelse($incidents as $i)<p>{{ $i->service }} · {{ $i->started_at }} to {{ $i->ended_at??'Ongoing' }} · {{ $i->excluded?'Excluded':'Recorded' }} — {{ $i->description }}</p>@empty<p>No recorded incidents.</p>@endforelse {{ $incidents->links() }}</section>
@endsection
