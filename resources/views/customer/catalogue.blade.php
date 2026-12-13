@extends('customer.layout')
@section('content')
<h1>Service catalogue</h1><p>Prices are indicative until your order is approved. No card will be charged and no server will be provisioned by adding a product to the cart.</p>
@include('platform.launch-bundles',['launchBundles'=>\App\Commercial\LaunchCatalogue::bundles(),'customerCatalogue'=>true])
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
<form method="post" enctype="multipart/form-data" action="{{ route('platform.customer.order') }}">@csrf<input type="hidden" name="order_type" value="publisher_package"><input type="hidden" name="nonce" value="{{ $packageNonce }}"><h3>Set up your publication</h3>
<label>Publication name<input name="publisher_name" maxlength="150" value="{{ old('publisher_name') }}" placeholder="Your news brand"></label>
<label>Platform subdomain prefix<input name="publisher_slug" maxlength="50" pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?" value="{{ old('publisher_slug') }}" placeholder="your-news"><small>Platform suffix: {{ config('lnn.publisher_base_domain')?:'Not configured' }}</small></label>
<label>Custom domain (optional)<input name="custom_domain" maxlength="253" value="{{ old('custom_domain') }}" placeholder="news.example.com"><small>Must be owned by you and verified. Custom domains require reviewed setup.</small></label>
<label>Brand accent<input type="color" name="primary_color" value="{{ old('primary_color','#b4232b') }}"></label>
<label>Header colour<input type="color" name="secondary_color" value="{{ old('secondary_color','#142539') }}"></label>
@if(config('commercial.self_service_enabled')&&app(\App\Billing\StripeCheckout::class)->packageLiveEnabled())
<label>Logo (optional for instant setup)<input type="file" name="logo_upload" accept="image/png,image/jpeg,image/webp"><small>Up to 5 MB. Reviewed packages can upload branding once linked.</small></label>
<label><input type="checkbox" name="self_service" value="1"> Instant setup and secure checkout (eligible local managed hosting, platform subdomain, matching monthly/annual terms only).</label>
@endif
<label>Other requirements<textarea name="note" maxlength="1000">{{ old('note') }}</textarea></label>
<label><input type="checkbox" name="confirmed" value="1" required> Confirm the quoted terms and setup. Instant setup proceeds to Stripe; reviewed setup does not collect payment.</label><button>Continue</button></form>
@endif
</section>
<h2>Additional services</h2>
@forelse($products as $p)<section class="card"><h2>{{ $p->name }}</h2><p>{{ $p->kind }} · £{{ number_format($p->amount_pence/100,2) }} / {{ $p->interval }}</p><p>{{ $p->description }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><label>Quantity (0 removes) <input name="quantity" type="number" min="0" max="10" value="{{ $cart[$p->id] ?? 1 }}" required></label><button>Update cart</button></form></section>@empty<p>No products currently available.</p>@endforelse
{{ $products->links() }}<a href="{{ route('platform.customer.orders') }}">Review cart and orders</a>
@endsection
