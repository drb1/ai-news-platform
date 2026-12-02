@extends('platform.layout')
@section('title','Billing orders')
@section('content')
<h1>Billing orders</h1><p class="muted">Sandbox transaction history only. These amounts are not business revenue or tax invoices.</p>
<section class="panel"><h2>Fulfilled test payments</h2>@forelse($totals as $total)<p>{{ $total->currency }} {{ number_format($total->total/100,2) }}</p>@empty<p>No fulfilled test payments.</p>@endforelse<p>Orders requiring manual review: {{ $review }}</p></section>
<section class="panel"><div class="table-scroll"><table><thead><tr><th>Reference</th><th>Organisation</th><th>Purpose</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody>@forelse($orders as $o)<tr><td>{{ $o->reference }}</td><td>{{ $o->organisation->name }}</td><td>{{ $o->purpose }} {{ $o->period }}</td><td>{{ $o->currency }} {{ number_format($o->amount_minor/100,2) }}</td><td>{{ $o->status }}</td><td>{{ $o->created_at }}</td></tr>@empty<tr><td colspan="6">No orders</td></tr>@endforelse</tbody></table></div>{{ $orders->links() }}</section>
@endsection
