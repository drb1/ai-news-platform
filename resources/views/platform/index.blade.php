@extends('platform.layout')
@section('title','Overview')
@section('content')
<h1>Business overview</h1><p class="muted">Publisher and licence activity. Payment revenue is not tracked yet.</p>
<div class="metrics">@foreach($counts as $label=>$count)<section class="panel"><span class="muted">{{ ucfirst(str_replace('_',' ',$label)) }}</span><strong class="metric">{{ number_format($count) }}</strong></section>@endforeach</div>
<section class="panel"><h2>Licence portfolio</h2><div class="metrics">@forelse($kinds as $kind)<div><strong class="metric">{{ $kind->total }}</strong>{{ ucfirst($kind->kind) }}</div>@empty<p>No licences yet.</p>@endforelse</div></section>
<section class="panel"><h2>AI operation attempts this month</h2>@include('platform.usage')</section>
<section class="panel"><h2>Recent administrative actions</h2>@include('platform.audit-table')</section>
@endsection
