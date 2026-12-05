@extends('platform.layout')
@section('title','Billing orders')
@section('content')
<h1>Billing orders</h1><p class="muted">Live and sandbox payments are separated. Gross fulfilled amounts are not net revenue or tax invoices. Refunds and disputes require operator reconciliation.</p>
<section class="panel"><h2>Fulfilled live payments (gross)</h2>
@forelse($liveTotals as $total)
<p>{{ $total->currency }} {{ number_format($total->total/100,2) }}</p>
@empty
<p>No fulfilled live payments.</p>
@endforelse
<h2>Fulfilled test payments</h2>@forelse($totals as $total)<p>{{ $total->currency }} {{ number_format($total->total/100,2) }}</p>@empty<p>No fulfilled test payments.</p>@endforelse<p>Orders requiring manual review: {{ $review }}</p></section>
<section class="panel"><div class="table-scroll"><table><thead><tr><th>Reference</th><th>Organisation</th><th>Purpose</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody>@forelse($orders as $o)<tr><td>{{ $o->reference }}</td><td>{{ $o->organisation->name }}</td><td>{{ $o->purpose }} {{ $o->period }} ({{ $o->test_mode?'Test':'Live' }})</td><td>{{ $o->currency }} {{ number_format($o->amount_minor/100,2) }}</td><td>{{ $o->status }}</td><td>{{ $o->created_at }}</td></tr>@empty<tr><td colspan="6">No orders</td></tr>@endforelse</tbody></table></div>{{ $orders->links() }}</section>
<section class="panel"><h2>Recent recurring invoices</h2>
@forelse($recurringInvoices as $invoice)
<p>{{ $invoice->stripe_invoice }} · {{ $invoice->currency }} {{ number_format($invoice->amount_minor/100,2) }} · {{ $invoice->status }} · paid period ends {{ $invoice->period_end }}</p>
@empty
<p>No reconciled recurring invoices.</p>
@endforelse
</section>
@endsection
