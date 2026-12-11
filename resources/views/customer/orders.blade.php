@extends('customer.layout')
@section('content')
<h1>Cart &amp; orders</h1>
<section class="card"><h2>Shopping cart</h2><form method="post" action="{{ route('platform.customer.promotion') }}">@csrf<label>Promotion code (blank removes) <input name="code" value="{{ session('customer_promotion') }}" maxlength="40"></label><button>Apply</button></form>@if($promotion)<p>{{ $promotion->code }} — {{ $promotion->percent }}% on eligible lines, subject to approval. Does not change recurring charges.</p>@endif @if($agreement)<p><a href="{{ route('platform.customer.agreements') }}">Review and accept agreement {{ $agreement->version }}</a></p>@endif
@forelse($products as $p)<p>{{ $p->name }} × {{ $cart[$p->id] }} · £{{ number_format($p->amount_pence*$cart[$p->id]/100,2) }} / {{ $p->interval }} @if($promotion) · Discount £{{ number_format(app(\App\Commercial\CommercialTerms::class)->discount($p,$cart[$p->id],$promotion)/100,2) }} @endif {{ $p->active?'':'(unavailable)' }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><input type="hidden" name="quantity" value="0"><button class="secondary">Remove</button></form>@empty<p>Your cart is empty.</p>@endforelse
@if($products->count())<form method="post" action="{{ route('platform.customer.order') }}">@csrf<input type="hidden" name="nonce" value="{{ $nonce }}"><label>Requirements <textarea name="note" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirmed" value="1" required> Request operator review. No automatic charge or VPS order.</label><button>Submit order request</button></form>@endif
<a href="{{ route('platform.customer.catalogue') }}">Browse catalogue</a></section>
<section class="card"><h2>Order history</h2>@forelse($orders as $o)<article><h3>Order #{{ $o->id }} — {{ $o->status }}</h3>@if($o->package_quote)@php $package=json_decode($o->package_quote,true); @endphp
<p>{{ $package['package'] }} · {{ $package['plan_name'] }} — {{ $package['currency'] }} {{ number_format($package['software_amount_minor']/100,2) }} / {{ $package['software_period'] }}</p>@if($package['hosting'])<p>Hosting {{ $package['hosting']['name'] }} — £{{ number_format($package['hosting']['first_period_pence']/100,2) }} / {{ $package['hosting']['interval'] }}</p>@endif
@if($o->provisioned_organisation_id)<p>Publisher linked. <a href="{{ route('platform.customer.index') }}">Open My services</a> for its status.</p>@endif
@php $payment=($packagePayments[$o->id]??collect())->first(); @endphp
@if($payment)<p>Checkout: {{ $payment->status }} · £{{ number_format($payment->amount_minor/100,2) }} · Reference {{ $payment->reference }}</p>@if($payment->status==='pending')<p>Payment confirmation is pending. Resume the same checkout or refresh its status.</p>@elseif($payment->status==='expired')<p>Checkout expired. Reopen the existing setup if the agreed terms are still available.</p>@endif
@if($o->status==='approved'&&in_array($payment->status,['pending','expired'],true)&&app(\App\Billing\StripeCheckout::class)->packageLiveEnabled())
<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<button>{{ $payment->status==='expired'?'Restart expired checkout':'Resume checkout / check payment' }}</button></form>
@endif
@endif
@endif
@if(isset($renewalQuotes[$o->id]))
@php $renewal=$renewalQuotes[$o->id]; @endphp
<section class="workspace-tile"><h4>Renew subscription</h4><p>Service period {{ $renewal['start'] }} – {{ $renewal['end'] }} (exclusive)</p><p>Software £{{ number_format(($renewal['amount']-$renewal['hosting'])/100,2) }} + hosting £{{ number_format($renewal['hosting']/100,2) }} = <strong>£{{ number_format($renewal['amount']/100,2) }}</strong></p>
@if($agreement)<p><a href="{{ route('platform.customer.agreements') }}">Review current agreement</a></p>@endif
<form method="post" action="{{ route('platform.customer.package.renew',$o->id) }}">@csrf<input type="hidden" name="amount" value="{{ $renewal['amount'] }}"><input type="hidden" name="period_start" value="{{ $renewal['start'] }}"><label><input type="checkbox" name="confirmed" value="1" required> I accept the quoted renewal period and price. This is a one-time payment, not a recurring card authorisation.</label><button>Pay or resume renewal</button></form>
</section>
@endif
@foreach(($renewalPayments[$o->id]??collect())->take(5) as $renewalPayment)<p>Renewal {{ $renewalPayment->service_period_start }} – {{ $renewalPayment->service_period_end }}: {{ $renewalPayment->status }} · £{{ number_format($renewalPayment->amount_minor/100,2) }}</p>@endforeach
@foreach($items[$o->id]??[] as $item)<p>{{ $item->name }} × {{ $item->quantity }} · £{{ number_format($item->unit_pence*$item->quantity/100,2) }} / {{ $item->interval }} · Discount £{{ number_format($item->discount_pence/100,2) }}</p>@endforeach @if($o->operator_note)<p>Operator: {{ $o->operator_note }}</p>@endif</article>@empty<p>No orders yet.</p>@endforelse {{ $orders->links() }}</section>
@endsection
