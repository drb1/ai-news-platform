@extends('customer.layout')
@section('content')
<h1>Notifications</h1>@forelse($notices as $n)<section class="card"><h2>{{ $n->subject }}</h2><p>{{ $n->body }}</p><p>{{ $n->created_at }}</p></section>@empty<p>No notifications yet.</p>@endforelse {{ $notices->links() }}
@endsection
