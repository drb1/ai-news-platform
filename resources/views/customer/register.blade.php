@extends('customer.layout')
@section('content')
<section class="panel login"><h1>Create your customer account</h1><p>Verify your email to request services. Registration does not purchase hosting or charge a card.</p><form method="post" action="{{ route('platform.customer.register.save') }}">@csrf<label>Name <input name="name" required maxlength="150"></label><label>Email <input name="email" type="email" required></label><label>Password <input name="password" type="password" autocomplete="new-password" minlength="12" required></label><label>Confirm password <input name="password_confirmation" type="password" autocomplete="new-password" required></label><button>Register</button></form></section>
@endsection
