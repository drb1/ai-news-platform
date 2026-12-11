@extends('customer.layout')
@section('content')
<h1>Service catalogue</h1><p>Prices are indicative until your order is approved. No card will be charged and no server will be provisioned by adding a product to the cart.</p>
<section class="card"><h2>Choose your publishing package</h2><p>Software or Software + AI, with optional managed hosting. Prices are drawn from the current catalogue. Your request is reviewed before payment or setup.</p>
<form method="get" action="{{ route('platform.customer.catalogue') }}">
<label>Software plan and billing period<select name="price" required>
<option value="">Select a plan</option>
@foreach($planGroups as $group)
@foreach($group['currencies'] as $currency=>$periods)
@foreach($periods as $period=>$price)
@if(!($group['plan']->included_ai_daily!==null&&$period==='lifetime'))
<option value="{{ $price->id }}" @selected((string)request('price')===(string)$price->id)>{{ $group['plan']->name }} · {{ $currency }} {{ number_format($price->amount_minor/100,2) }} / {{ $period }}</option>
@endif
@endforeach
@endforeach
@endforeach
</select></label>
<label>Managed hosting (optional; GBP plans only)<select name="hosting"><option value="">Own server</option>@foreach($hostingPackages as $h)<option value="{{ $h->id }}" @selected((string)request('hosting')===(string)$h->id)>{{ $h->name }} · £{{ number_format($h->price_pence/100,2) }}/month</option>@endforeach</select></label>
<label>Hosting billing interval<select name="hosting_interval"><option value="monthly">Monthly</option><option value="annual" @selected(request('hosting_interval')==='annual')>Annual</option></select></label>
<button>Review package</button></form>
@if($package)
<h3>{{ $package['package'] }} — {{ $package['plan_name'] }}</h3>
<p>Software: {{ $package['currency'] }} {{ number_format($package['software_amount_minor']/100,2) }} / {{ $package['software_period'] }}</p>
@if($package['hosting'])<p>Hosting: {{ $package['hosting']['name'] }} · £{{ number_format($package['hosting']['first_period_pence']/100,2) }} / {{ $package['hosting']['interval'] }}</p><p><strong>First period total: £{{ number_format(($package['software_amount_minor']+$package['hosting']['first_period_pence'])/100,2) }}</strong></p>@else<p>Independent hosting: a registered server and technical review are required.</p>@endif
@if($package['included_ai_daily']!==null)<p>Included daily AI operations: @foreach($package['included_ai_daily'] as $kind=>$count){{ ucfirst($kind) }} {{ $count }}@unless($loop->last), @endunless @endforeach. Additional usage uses prepaid credits.</p>@endif
@if($packageAgreement)<p><a href="{{ route('platform.customer.agreements') }}">Review and accept the current agreement</a></p>@endif
<form method="post" action="{{ route('platform.customer.order') }}">@csrf<input type="hidden" name="order_type" value="publisher_package"><input type="hidden" name="nonce" value="{{ $packageNonce }}"><label>Publisher name, domain and requirements<textarea name="note" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirmed" value="1" required> Request the reviewed package; no automatic charge or deployment.</label><button>Submit package request</button></form>
@endif
</section>
<h2>Additional services</h2>
@forelse($products as $p)<section class="card"><h2>{{ $p->name }}</h2><p>{{ $p->kind }} · £{{ number_format($p->amount_pence/100,2) }} / {{ $p->interval }}</p><p>{{ $p->description }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><label>Quantity (0 removes) <input name="quantity" type="number" min="0" max="10" value="{{ $cart[$p->id] ?? 1 }}" required></label><button>Update cart</button></form></section>@empty<p>No products currently available.</p>@endforelse
{{ $products->links() }}<a href="{{ route('platform.customer.orders') }}">Review cart and orders</a>
@endsection
