@extends('platform.layout')
@section('title','Hosting packages & billing')
@section('content')
<p>Changing scheduled billing dates, price or interval revokes existing recurring payment authorisations. The customer must approve the revised terms again.</p>
@if(session('hosting_checkout_url'))<p><a href="{{ session('hosting_checkout_url') }}" rel="noopener noreferrer" target="_blank">Open secure Stripe checkout link</a> — copy the link for the customer.</p>@endif

<h1>Hosting packages &amp; billing</h1>
<p>Independent of CMS and AI charges. Amounts are GBP pence; statements are not VAT invoices. Manual payment reconciliation only. An empty next billing date disables recurring statements.</p>
<section class="card"><h2>New package</h2><form method="post" action="{{ route('platform.hosting.package') }}">@csrf
<label>Name <input name="name" maxlength="120" required></label><label>Monthly equivalent (pence) <input type="number" name="price_pence" min="0" required></label><label>Advisory storage budget (GiB) <input type="number" name="storage_warning_gib" min="1"></label><button>Create package</button></form>
@foreach($packages as $p)<p>{{ $p->name }} — £{{ number_format($p->price_pence/100,2) }}/month · {{ $p->storage_warning_gib ?? 'No' }} storage warning (GiB)</p>@endforeach
</section>
<section class="card"><h2>Publisher billing schedules</h2><p>First record an integrated publisher contract in Hosting management. Assign a package or custom price. Annual amounts are twelve times the monthly equivalent.</p>
@foreach($contracts as $c)
<details><summary>{{ $c->domain }} — £{{ number_format($c->monthly_price_pence/100,2) }}/month · {{ $c->billing_interval }} · next {{ $c->next_bill_on ?? 'not scheduled' }}</summary>
<form method="post" action="{{ route('platform.hosting.schedule',$c->publisher_site_id) }}">@csrf
<label>Package <select name="package_id"><option value="">Custom</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected($c->hosting_package_id==$p->id)>{{ $p->name }}</option>@endforeach</select></label>
<label>Custom monthly equivalent (pence) <input type="number" name="price_pence" min="0" value="{{ $c->monthly_price_pence }}"></label>
<label>Custom advisory storage (GiB) <input type="number" name="storage_warning_gib" min="1" value="{{ $c->storage_warning_gib }}"></label>
<label>Frequency <select name="billing_interval"><option value="monthly" @selected($c->billing_interval==='monthly')>Monthly</option><option value="annual" @selected($c->billing_interval==='annual')>Annual</option></select></label>
<label>Next period starts <input type="date" name="next_bill_on" value="{{ $c->next_bill_on }}"></label><button>Save schedule</button></form></details>
@endforeach
{{ $contracts->links() }}</section>
<section class="card"><h2>Hosting statements</h2>
@foreach($invoices as $i)<div><p>#{{ $i->id }} · {{ $i->domain }} · {{ $i->period_start }} to {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }}</p>
@if($i->state==='open')@if(app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.hosting.payment.checkout',['kind'=>'shared','invoice'=>$i->id]) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Create a {{ app(\App\Hosting\HostingPayments::class)->mode() }} Stripe payment link for this statement</label><button>Generate checkout link</button></form>@endif<form method="post" action="{{ route('platform.hosting.paid',$i->id) }}">@csrf<label>External payment reference <input name="reference" maxlength="150" required></label><label><input type="checkbox" name="confirmed" value="1" required> Payment received and independently reconciled</label><button>Record payment</button></form>@endif</div>@endforeach
{{ $invoices->links() }}</section>
@endsection
