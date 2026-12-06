@extends('customer.layout')
@section('content')
<h1>Cart &amp; orders</h1>
<section class="card"><h2>Shopping cart</h2>@forelse($products as $p)<p>{{ $p->name }} × {{ $cart[$p->id] }} · £{{ number_format($p->amount_pence*$cart[$p->id]/100,2) }} / {{ $p->interval }} {{ $p->active?'':'(unavailable)' }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><input type="hidden" name="quantity" value="0"><button class="secondary">Remove</button></form>@empty<p>Your cart is empty.</p>@endforelse
@if($products->count())<form method="post" action="{{ route('platform.customer.order') }}">@csrf<input type="hidden" name="nonce" value="{{ $nonce }}"><label>Requirements <textarea name="note" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirmed" value="1" required> Request operator review. No automatic charge or VPS order.</label><button>Submit order request</button></form>@endif
<a href="{{ route('platform.customer.catalogue') }}">Browse catalogue</a></section>
<section class="card"><h2>Order history</h2>@forelse($orders as $o)<article><h3>Order #{{ $o->id }} — {{ $o->status }}</h3>@foreach($items[$o->id]??[] as $item)<p>{{ $item->name }} × {{ $item->quantity }} · £{{ number_format($item->unit_pence*$item->quantity/100,2) }} / {{ $item->interval }}</p>@endforeach @if($o->operator_note)<p>Operator: {{ $o->operator_note }}</p>@endif</article>@empty<p>No orders yet.</p>@endforelse {{ $orders->links() }}</section>
@endsection
