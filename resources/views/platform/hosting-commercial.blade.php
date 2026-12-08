@extends('platform.layout')
@section('title','Hosting packages & billing')
@section('content')
<p>Changing scheduled billing dates, price or interval revokes existing recurring payment authorisations. The customer must approve the revised terms again.</p>
@if(session('hosting_checkout_url'))<p><a href="{{ session('hosting_checkout_url') }}" rel="noopener noreferrer" target="_blank">Open secure Stripe checkout link</a> — copy the link for the customer.</p>@endif

<h1>Hosting subscriptions</h1>@if(request()->integer('website')>0)<p><a href="{{ route('platform.hosting.commercial') }}">View all publishers</a> · Showing selected publisher</p>@endif
<p>Independent of CMS and AI charges. Prices are in pounds (£). Statements are not VAT invoices. Manual payment reconciliation only. An empty next billing date disables recurring statements.</p>
<section class="card"><details @if($errors->any()) open @endif><summary>Create a hosting package</summary><form method="post" action="{{ route('platform.hosting.package') }}">@csrf
<label>Name <input name="name" maxlength="120" required></label><label>Monthly price (£) <input type="number" name="price_gbp" min="0" max="100000" step="0.01" required></label><label>Advisory storage budget (GiB) <input type="number" name="storage_warning_gib" min="1"></label><button>Create package</button></form></details><h2>Available packages</h2>
@foreach($packages as $p)<p>{{ $p->name }} — £{{ number_format($p->price_pence/100,2) }}/month · {{ $p->storage_warning_gib ?? 'No' }} storage warning (GiB)</p>@endforeach
</section>
<section class="card"><h2>Publisher billing schedules</h2><p>All centrally hosted publishers are listed, including those without a contract. Assign a package or custom price directly here. Leave the next billing date blank to avoid scheduling statements. Annual amounts are twelve times the monthly equivalent. Dedicated remote installations are managed separately.</p>
@forelse($contracts as $c)
<details @if(!$c->contract_id||request()->integer('website')===$c->publisher_site_id||$errors->any()) open @endif><summary>{{ $c->name }} — {{ $c->domain }} · @if($c->contract_id)£{{ number_format($c->monthly_price_pence/100,2) }}/month · {{ $c->billing_interval }} · next {{ $c->next_bill_on ?? 'not scheduled' }}@else No hosting contract — assign package or custom terms @endif</summary>
<form method="post" action="{{ route('platform.hosting.schedule',$c->publisher_site_id) }}">@csrf
<label>Package <select name="package_id"><option value="">Custom</option>@foreach($packages as $p)<option value="{{ $p->id }}" @selected($c->hosting_package_id==$p->id)>{{ $p->name }}</option>@endforeach</select></label>
<label>Custom monthly price (£) <input type="number" name="price_gbp" min="0" max="100000" step="0.01" value="{{ $c->monthly_price_pence===null?'':number_format($c->monthly_price_pence/100,2,'.','') }}"></label>
<label>Custom storage warning (GiB) <input type="number" name="storage_warning_gib" min="1" value="{{ $c->storage_warning_gib }}"></label>
<label>Frequency <select name="billing_interval"><option value="monthly" @selected(($c->billing_interval??'monthly')==='monthly')>Monthly</option><option value="annual" @selected($c->billing_interval==='annual')>Annual</option></select></label>
<label>Start billing (optional) <input type="date" name="next_bill_on" value="{{ $c->next_bill_on }}"></label><button>{{ $c->contract_id?'Save schedule':'Assign hosting terms' }}</button></form></details>
@empty<p>No centrally hosted publishers. Create a publisher first.</p>@endforelse
{{ $contracts->links() }}</section>
<section class="card"><h2>Hosting statements</h2>
@forelse($invoices as $i)<div><p>#{{ $i->id }} · {{ $i->domain }} · {{ $i->period_start }} to {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }}</p>
@if($i->state==='open')@if(app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.hosting.payment.checkout',['kind'=>'shared','invoice'=>$i->id]) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Create a {{ app(\App\Hosting\HostingPayments::class)->mode() }} Stripe payment link for this statement</label><button>Generate checkout link</button></form>@endif<form method="post" action="{{ route('platform.hosting.paid',$i->id) }}">@csrf<label>External payment reference <input name="reference" maxlength="150" required></label><label><input type="checkbox" name="confirmed" value="1" required> Payment received and independently reconciled</label><button>Record payment</button></form>@endif</div>@empty<p class="muted">No hosting statements yet.</p>@endforelse
{{ $invoices->links() }}</section>
@endsection
