@extends('customer.layout')
@section('content')
<h1>Cart &amp; orders</h1>
<section class="card"><h2>Shopping cart</h2><form method="post" action="{{ route('platform.customer.promotion') }}">@csrf<label>Promotion code (blank removes) <input name="code" value="{{ session('customer_promotion') }}" maxlength="40"></label><button>Apply</button></form>@if($promotion)<p>{{ $promotion->code }} — {{ $promotion->percent }}% on eligible lines, subject to approval. Does not change recurring charges.</p>@endif @if($agreement)<p><a href="{{ route('platform.customer.agreements') }}">Review and accept agreement {{ $agreement->version }}</a></p>@endif
@forelse($products as $p)<p>{{ $p->name }} × {{ $cart[$p->id] }} · £{{ number_format($p->amount_pence*$cart[$p->id]/100,2) }} / {{ $p->interval }} @if($promotion) · Discount £{{ number_format(app(\App\Commercial\CommercialTerms::class)->discount($p,$cart[$p->id],$promotion)/100,2) }} @endif {{ $p->active?'':'(unavailable)' }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><input type="hidden" name="quantity" value="0"><button class="secondary">Remove</button></form>@empty<p>Your cart is empty.</p>@endforelse
@if($products->count())<form method="post" action="{{ route('platform.customer.order') }}">@csrf<input type="hidden" name="nonce" value="{{ $nonce }}"><label>Requirements <textarea name="note" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirmed" value="1" required> Request operator review. No automatic charge or VPS order.</label><button>Submit order request</button></form>@endif
<a href="{{ route('platform.customer.catalogue') }}">Browse catalogue</a></section>
<section class="card"><h2>Order history</h2>@forelse($orders as $o)<article>@php $life=[]; @endphp<h3>Order #{{ $o->id }} — {{ $o->status }}</h3>@if($o->package_quote)@php $originalPackage=json_decode($o->package_quote,true); $package=(json_decode($o->onboarding_details??'{}',true)['current_quote']??$originalPackage); @endphp
<p>{{ $package['package'] }} · {{ $package['plan_name'] }} — {{ $package['currency'] }} {{ number_format($package['software_amount_minor']/100,2) }} / {{ $package['software_period'] }}</p>@if($package['hosting'])<p>Hosting {{ $package['hosting']['name'] }} — £{{ number_format($package['hosting']['first_period_pence']/100,2) }} / {{ $package['hosting']['interval'] }}</p>@endif
@if($o->provisioned_organisation_id)<p>Publisher linked. <a href="{{ route('platform.customer.index') }}">Open My services</a> for its status.</p>@endif
@php $payment=($packagePayments[$o->id]??collect())->first(); @endphp
@if($payment)<p>Checkout: {{ $payment->status }} · £{{ number_format($payment->amount_minor/100,2) }} · Reference {{ $payment->reference }}</p>@if($payment->status==='pending')<p>Payment confirmation is pending. Resume the same checkout or refresh its status.</p>@elseif($payment->status==='expired')<p>Checkout expired. Reopen the existing setup if the agreed terms are still available.</p>@endif
@if($o->status==='approved'&&in_array($payment->status,['pending','expired'],true)&&app(\App\Billing\StripeCheckout::class)->packageLiveEnabled())
<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<button>{{ $payment->status==='expired'?'Restart expired checkout':'Resume checkout / check payment' }}</button></form>
@endif
@endif
@endif
@if($o->status==='fulfilled'&&$o->package_quote)
@php $renewal=$renewalOffers[$o->id]??null; $lastRenewal=($renewalPayments[$o->id]??collect())->first(); $life=$lifecycleOptions[$o->id]??[]; @endphp
@if($lastRenewal)<p>Latest renewal: {{ $lastRenewal->status }} · £{{ number_format($lastRenewal->amount_minor/100,2) }} · Reference {{ $lastRenewal->reference }}</p>@endif
@if($lastRenewal&&$lastRenewal->hosting_autopay_mandate_id&&in_array($lastRenewal->status,['pending','review'],true))
<p>An automatic payment is outstanding. Do not attempt another payment before reconciliation.</p>
@if($lastRenewal->status==='review'&&$lastRenewal->stripe_payment)<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<input type="hidden" name="lifecycle_action" value="recover"><input type="hidden" name="billing_id" value="{{ $lastRenewal->id }}"><label><input type="checkbox" name="confirmed" value="1" required> Cancel the verified failed or action-required payment (only if no funds received) so I can retry manually.</label><button>Recover payment</button></form>@endif
@elseif($lastRenewal?->status==='review')<p>Contact support to reconcile the outstanding renewal before paying again.</p>
@elseif($renewal)
@if(isset($renewal['next_quote']))<p>New plan after verified renewal: <strong>{{ $renewal['next_quote']['plan_name'] }}</strong></p>@endif
<p>Next term: {{ $renewal['start'] }} – {{ $renewal['end'] }} (UTC, end exclusive). Software £{{ number_format($renewal['software']/100,2) }} + hosting £{{ number_format($renewal['hosting']/100,2) }} = <strong>£{{ number_format($renewal['total']/100,2) }}</strong>.</p>
<p>One-time renewal. To authorise future automatic payments, visit <a href="{{ route('platform.customer.autopay') }}">Automatic payments</a>. Late renewal retains the original period dates.</p>
<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf
<input type="hidden" name="renewal_start" value="{{ $renewal['start'] }}"><input type="hidden" name="renewal_amount" value="{{ $renewal['total'] }}"><input type="hidden" name="renewal_plan" value="{{ $renewal['plan_id'] }}"><input type="hidden" name="renewal_period" value="{{ $renewal['period'] }}">
<label><input type="checkbox" name="renewal_confirmed" value="1" required> I agree to pay the displayed amount for this period.</label>
<button>{{ $lastRenewal?->status==='pending'?'Resume renewal / check payment':'Renew subscription' }}</button></form>
@elseif($lastRenewal?->status==='pending'||$lastRenewal?->status==='review')<p>Contact support to reconcile the outstanding renewal before paying again.</p>@endif
@endif
@if($o->status==='fulfilled'&&!empty($life))
<details><summary>Subscription preferences</summary>
<p>Current paid term ends {{ $life['terms']['start'] }} (UTC). Changes preserve the current service until renewal; plan changes take effect only after payment. Monthly and annual changes can take effect at renewal. <a href="{{ route('platform.customer.tickets') }}">Contact support</a> for changes requiring hosting migration.</p>
@if($life['cancel_at'])<p>Cancellation scheduled for {{ $life['cancel_at'] }}.</p>@endif
@if($life['next_quote'])<p>Next requested plan: {{ $life['next_quote']['plan_name'] }}. Confirm its renewal separately on or after the current term ends.</p>@endif
<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<input type="hidden" name="lifecycle_action" value="{{ $life['cancel_at']?'resume':'cancel' }}"><label><input type="checkbox" name="confirmed" value="1" required> {{ $life['cancel_at']?'Resume future renewal eligibility (new card consent required)':'Stop future renewal and end service at expiry; retain content and records' }}</label><button>{{ $life['cancel_at']?'Resume subscription':'Cancel at end of term' }}</button></form>
@if(!$life['cancel_at']&&!empty($life['choices']))
<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<input type="hidden" name="lifecycle_action" value="change"><label>Next plan <select name="price_choice" required>@foreach($life['choices'] as $choice)<option value="{{ $choice['id'] }}:{{ $choice['total'] }}">{{ $choice['name'] }} — £{{ number_format($choice['total']/100,2) }}/{{ $choice['period'] }}</option>@endforeach</select></label><label><input type="checkbox" name="confirmed" value="1" required> Request this price at next renewal; revoke old recurring authorisation.</label><button>Schedule plan change</button></form>
@endif
@if($life['next_quote'])<form method="post" action="{{ route('platform.customer.package.checkout',$o->id) }}">@csrf<input type="hidden" name="lifecycle_action" value="clear_change"><label><input type="checkbox" name="confirmed" value="1" required> Keep the existing plan</label><button>Clear requested change</button></form>@endif
</details>
@endif
@foreach($items[$o->id]??[] as $item)<p>{{ $item->name }} × {{ $item->quantity }} · £{{ number_format($item->unit_pence*$item->quantity/100,2) }} / {{ $item->interval }} · Discount £{{ number_format($item->discount_pence/100,2) }}</p>@endforeach @if($o->operator_note)<p>Operator: {{ $o->operator_note }}</p>@endif</article>@empty<p>No orders yet.</p>@endforelse {{ $orders->links() }}</section>
@endsection
