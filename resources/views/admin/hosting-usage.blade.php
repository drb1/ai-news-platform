@extends('admin.layout')
@section('title','Hosting & usage')
@section('content')
<h1>Hosting &amp; usage</h1>
<div class="card"><h2>{{ $site->name }}</h2>
<p>{{ $remoteMode ? 'Independent installation; central billing is not stored here.' : 'Integrated hosting' }} · {{ $usage['health'] }}</p>
<p>Last measured: {{ $usage['measured_at'] ?? 'Unavailable' }}</p>
<p>Local media: {{ $usage['local_bytes']===null?'Unknown':number_format($usage['local_bytes']/1073741824,2).' GiB' }} · Object media: {{ $usage['object_bytes']===null?'Unknown':number_format($usage['object_bytes']/1073741824,2).' GiB' }}</p>
<p>Advisory media budget: {{ $usage['warning_gib'] ?? 'Not configured' }} GiB. {{ $usage['warning']===true?'Warning threshold exceeded.':($usage['warning']===false?'Below warning threshold.':'Threshold status unknown.') }}</p>
<p>Media only; database, CPU, memory and bandwidth are not measured per publisher. Incomplete or stale inventories are not considered quota compliance.</p>
</div>
@if($contract)<div class="card"><h2>Hosting agreement</h2><p>£{{ number_format($contract->monthly_price_pence/100,2) }} monthly equivalent · {{ $contract->billing_interval }} · Next billing date {{ $contract->next_bill_on ?? 'Not scheduled' }}</p>
<h3>Recent hosting statements</h3>@forelse($invoices as $i)<p>#{{ $i->id }} · {{ $i->period_start }} to {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }}</p>@empty<p>No statements yet.</p>@endforelse<p>Not tax invoices. Contact the platform operator for payment reconciliation.</p></div>@endif
@endsection
