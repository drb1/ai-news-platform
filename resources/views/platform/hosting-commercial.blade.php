@extends('platform.layout')
@section('title','Hosting packages & billing')
@section('content')
<h1>Hosting subscriptions</h1>
@if(request()->integer('website')>0)
    <p><a href="{{ route('platform.hosting.commercial') }}">View all publishers</a> · Showing selected publisher</p>
@endif
<p class="muted">Manage hosting packages and publisher billing. Software licences and AI usage are separate.</p>
@if(session('hosting_checkout_url'))
    <p><a href="{{ session('hosting_checkout_url') }}" rel="noopener noreferrer" target="_blank">Open secure Stripe checkout link</a> — copy the link for the customer.</p>
@endif
<div class="workspace-actions">
    <a class="workspace-button" href="#create-hosting-package">Create hosting package</a>
</div>
<section class="card">
    <h2>Hosting packages</h2>
    <p class="muted">Prices are monthly amounts in GBP. Annual billing is twelve times the monthly price. Changes apply only to future assignments, not existing customer contracts.</p>
    @forelse($packages as $p)
        <article class="workspace-tile">
            <h3>{{ $p->name }} · {{ $p->active?'Available':'Retired' }}</h3>
            <p><strong>£{{ number_format($p->price_pence/100,2) }}/month</strong> · £{{ number_format($p->price_pence*12/100,2) }}/year</p>
            <p>Storage warning: {{ $p->storage_warning_gib===null?'Not set':$p->storage_warning_gib.' GiB' }}</p>
            @include('platform.storage-policy-summary',['storagePolicy'=>$p->storage_policy])
            <details @if((string)old('editing_package')===(string)$p->id && $errors->any()) open @endif>
                <summary>Edit package</summary>
                <form method="post" action="{{ route('platform.hosting.package.update',$p->id) }}">
                    @csrf
                    <input type="hidden" name="editing_package" value="{{ $p->id }}">
                    <div class="fields">
                        <label>Package name<input name="name" maxlength="120" required value="{{ (string)old('editing_package')===(string)$p->id?old('name',$p->name):$p->name }}"></label>
                        <label>Monthly price (£)<input type="number" name="price_gbp" min="0" max="100000" step="0.01" required value="{{ (string)old('editing_package')===(string)$p->id?old('price_gbp',number_format($p->price_pence/100,2,'.','')):number_format($p->price_pence/100,2,'.','') }}"></label>
                        <label>Storage warning (GiB)<input type="number" name="storage_warning_gib" min="1" max="100000" value="{{ (string)old('editing_package')===(string)$p->id?old('storage_warning_gib',$p->storage_warning_gib):$p->storage_warning_gib }}"></label>
                        <label>Availability<select name="active"><option value="1" @selected($p->active)>Available for new publishers</option><option value="0" @selected(!$p->active)>Retired — existing contracts retained</option></select></label>
                    </div>
                    @include('platform.storage-policy-fields',['storagePolicy'=>$p->storage_policy])
                    <p class="muted">Legacy combined warnings and existing manual hard quotas remain independent.</p>
                    <button>Save package</button>
                </form>
            </details>
        </article>
    @empty
        <p>No hosting packages yet. Create your first package below.</p>
    @endforelse
</section>
<section class="card" id="create-hosting-package">
    <h2>Create a hosting package</h2>
    <form method="post" action="{{ route('platform.hosting.package') }}">
        @csrf
        <div class="fields">
            <label>Package name<input name="name" maxlength="120" placeholder="Starter" required value="{{ old('editing_package')?null:old('name') }}"></label>
            <label>Monthly price (£)<input type="number" name="price_gbp" min="0" max="100000" step="0.01" placeholder="2.99" required value="{{ old('editing_package')?null:old('price_gbp') }}"></label>
            <label>Storage warning (GiB)<input type="number" name="storage_warning_gib" min="1" max="100000" placeholder="4" value="{{ old('editing_package')?null:old('storage_warning_gib') }}"></label>
        </div>
        <p class="muted">Use the agreed monthly price in pounds. For example, 2.99 means £2.99 per month. Leave the storage warning blank if no advisory budget is agreed.</p>
        @include('platform.storage-policy-fields',['storagePolicy'=>null])
        <button>Create package</button>
    </form>
</section>
<section class="card"><h2>Publisher billing schedules</h2><p>All centrally hosted publishers are listed, including those without a contract. Assign a package or custom price directly here. Leave the next billing date blank to avoid scheduling statements. Annual amounts are twelve times the monthly equivalent. Dedicated remote installations are managed separately. Changing a billing date, price or frequency may require renewed payment authorisation. Statements are not VAT invoices.</p>
@forelse($contracts as $c)
<details @if(!$c->contract_id||request()->integer('website')===$c->publisher_site_id||$errors->any()) open @endif><summary>{{ $c->name }} — {{ $c->domain }} · @if($c->contract_id)£{{ number_format($c->monthly_price_pence/100,2) }}/month · {{ $c->billing_interval }} · next {{ $c->next_bill_on ?? 'not scheduled' }}@else No hosting contract — assign package or custom terms @endif</summary>
<form method="post" action="{{ route('platform.hosting.schedule',$c->publisher_site_id) }}">@csrf
<label>Package
<select name="package_id">
    @if($c->contract_id)
        <option value="keep">Keep existing agreed price and storage terms</option>
    @endif
    <option value="">Custom price and storage terms</option>
    @foreach($packages as $p)
        @if($p->active)
            <option value="{{ $p->id }}">{{ $p->name }} — £{{ number_format($p->price_pence/100,2) }}/month</option>
        @endif
    @endforeach
</select>
<small>Choose a package explicitly to replace existing terms with its current price.</small>
</label>
<label>Custom monthly price (£) <input type="number" name="price_gbp" min="0" max="100000" step="0.01" value="{{ $c->monthly_price_pence===null?'':number_format($c->monthly_price_pence/100,2,'.','') }}"></label>
<label>Custom storage warning (GiB) <input type="number" name="storage_warning_gib" min="1" value="{{ $c->storage_warning_gib }}"></label>
@include('platform.storage-policy-summary',['storagePolicy'=>$c->storage_policy])
@include('platform.storage-policy-fields',['storagePolicy'=>$c->storage_policy])
<p class="muted">Custom storage fields apply only when Custom terms is selected. Deactivate and stop media writers before changing allowances for an existing publisher.</p>
<label>Frequency <select name="billing_interval"><option value="monthly" @selected(($c->billing_interval??'monthly')==='monthly')>Monthly</option><option value="annual" @selected($c->billing_interval==='annual')>Annual</option></select></label>
<label>Start billing (optional) <input type="date" name="next_bill_on" value="{{ $c->next_bill_on }}"></label><button>{{ $c->contract_id?'Save schedule':'Assign hosting terms' }}</button></form></details>
@empty<p>No centrally hosted publishers. Create a publisher first.</p>@endforelse
{{ $contracts->links() }}</section>
<section class="card"><h2>Hosting statements</h2>
@forelse($invoices as $i)<div><p>#{{ $i->id }} · {{ $i->domain }} · {{ $i->period_start }} to {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }}</p>
@if($i->state==='open')@if(app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.hosting.payment.checkout',['kind'=>'shared','invoice'=>$i->id]) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Create a {{ app(\App\Hosting\HostingPayments::class)->mode() }} Stripe payment link for this statement</label><button>Generate checkout link</button></form>@endif<form method="post" action="{{ route('platform.hosting.paid',$i->id) }}">@csrf<label>External payment reference <input name="reference" maxlength="150" required></label><label><input type="checkbox" name="confirmed" value="1" required> Payment received and independently reconciled</label><button>Record payment</button></form>@endif</div>@empty<p class="muted">No hosting statements yet.</p>@endforelse
{{ $invoices->links() }}</section>
@endsection
