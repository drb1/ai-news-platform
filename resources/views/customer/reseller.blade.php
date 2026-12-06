@extends('customer.layout')
@section('content')
<h1>{{ $reseller->brand }} reseller overview</h1><p>{{ $accounts->total() }} assigned accounts. Account data and service management are restricted to individual customers and the operator.</p>@foreach($accounts as $a)<p>Customer #{{ $a->id }} · {{ $a->active?'Active':'Disabled' }}</p>@endforeach {{ $accounts->links() }}
@endsection
