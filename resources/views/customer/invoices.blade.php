@extends('customer.layout')
@section('content')
<h1>Issued invoices</h1><p>Issued invoices preserve supplier, billing identity, service period and amount. Payment status is shown separately in My services.</p>@forelse($documents as $d)<section class="card"><h2>{{ \App\Commercial\StatementPdf::invoicePrefix($d) }}{{ str_pad((string)$d->id,8,'0',STR_PAD_LEFT) }}</h2><p>{{ $d->issued_on }} · £{{ number_format($d->amount_pence/100,2) }} · {{ (int)$d->document_sequence>0?'Non-VAT credit note':'Non-VAT invoice' }}</p><a href="{{ route('platform.customer.invoice.pdf',$d->id) }}">Download PDF document</a></section>@empty<p>No issued invoices.</p>@endforelse {{ $documents->links() }}
@endsection
