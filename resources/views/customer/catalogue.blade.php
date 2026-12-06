@extends('customer.layout')
@section('content')
<h1>Service catalogue</h1><p>Prices are indicative until your order is approved. No card will be charged and no server will be provisioned by adding a product to the cart.</p>
@forelse($products as $p)<section class="card"><h2>{{ $p->name }}</h2><p>{{ $p->kind }} · £{{ number_format($p->amount_pence/100,2) }} / {{ $p->interval }}</p><p>{{ $p->description }}</p><form method="post" action="{{ route('platform.customer.cart') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><label>Quantity (0 removes) <input name="quantity" type="number" min="0" max="10" value="{{ $cart[$p->id] ?? 1 }}" required></label><button>Update cart</button></form></section>@empty<p>No products currently available.</p>@endforelse
{{ $products->links() }}<a href="{{ route('platform.customer.orders') }}">Review cart and orders</a>
@endsection
